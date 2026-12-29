import atexit
import logging
import os
import secrets
import tempfile
import threading
import time
from pathlib import Path

from dotenv import load_dotenv
from fastapi import FastAPI, File, Header, HTTPException, UploadFile
from faster_whisper import WhisperModel
from opentelemetry.exporter.otlp.proto.http._log_exporter import OTLPLogExporter
from opentelemetry.sdk._logs import LoggerProvider, LoggingHandler
from opentelemetry.sdk._logs.export import BatchLogRecordProcessor
from opentelemetry.sdk.resources import Resource
from posthog import Posthog
from posthog.integrations.asgi import PosthogASGIMiddleware

MAX_AUDIO_BYTES = 25 * 1024 * 1024
ALLOWED_EXTENSIONS = {
    ".webm", ".ogg", ".wav", ".mp3", ".mp4", ".m4a",
    ".flac", ".mpeg", ".mpga",
}

MODEL_SIZE = os.getenv("WHISPER_MODEL", "small")
DEVICE = os.getenv("WHISPER_DEVICE", "cpu")
COMPUTE_TYPE = os.getenv("WHISPER_COMPUTE_TYPE", "int8")
CPU_THREADS = max(1, int(os.getenv("WHISPER_CPU_THREADS", str(os.cpu_count() or 2))))
AUTH_TOKEN_FILE = os.getenv("LOCAL_TRANSCRIPTION_TOKEN_FILE", "")
AUTH_TOKEN = os.getenv("LOCAL_TRANSCRIPTION_TOKEN", "")

app = FastAPI(
    title="DAODES Local Transcription",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
)

# Variables already set by the process manager take precedence over this file.
load_dotenv(Path(__file__).with_name(".env"))

posthog_client: Posthog | None = None
_posthog_token = os.getenv("POSTHOG_PROJECT_TOKEN", "").strip()
_posthog_host = os.getenv("POSTHOG_HOST", "").strip()
if _posthog_token and _posthog_host:
    posthog_client = Posthog(
        _posthog_token,
        host=_posthog_host,
        enable_exception_autocapture=True,
    )
    atexit.register(posthog_client.shutdown)
    app.add_middleware(PosthogASGIMiddleware, client=posthog_client)
elif os.getenv("APP_ENV") != "production":
    _missing = "POSTHOG_HOST" if _posthog_token else "POSTHOG_PROJECT_TOKEN"
    logging.getLogger("uvicorn.error").warning(
        "%s variable required by PostHog is missing or un-configured, this causes events "
        "to be silently missed. This error stops appearing once %s is configured",
        _missing,
        _missing,
    )

# PostHog Logs. Only lines written to this logger are exported; it does not
# propagate, so the application's other logs and handlers are unaffected.
posthog_logger = logging.getLogger("daodes.transcription.posthog")
posthog_logger.setLevel(logging.INFO)
posthog_logger.propagate = False
posthog_logger.addHandler(logging.NullHandler())

posthog_logger_provider: LoggerProvider | None = None
if _posthog_token and _posthog_host:
    posthog_logger_provider = LoggerProvider(
        resource=Resource.create({"service.name": "daodes-transcription"}),
    )
    posthog_logger_provider.add_log_record_processor(
        BatchLogRecordProcessor(
            OTLPLogExporter(
                endpoint=f"{_posthog_host.rstrip('/')}/i/v1/logs",
                headers={"Authorization": f"Bearer {_posthog_token}"},
                timeout=5,
            )
        )
    )
    posthog_logger.addHandler(LoggingHandler(logger_provider=posthog_logger_provider))

_model = None
_model_lock = threading.Lock()


def get_auth_token() -> str:
    if AUTH_TOKEN:
        return AUTH_TOKEN
    if AUTH_TOKEN_FILE:
        try:
            return Path(AUTH_TOKEN_FILE).read_text(encoding="utf-8").strip()
        except OSError:
            return ""
    return ""


def capture_transcription_failed(reason: str) -> None:
    posthog_logger.log(
        logging.ERROR if reason == "inference_error" else logging.WARNING,
        "Voice transcription failed",
        extra={"reason": reason},
    )
    # The distinct id comes from the request context set by PosthogASGIMiddleware.
    if posthog_client is not None:
        posthog_client.capture("voice_transcription_failed", properties={"reason": reason})


@app.on_event("startup")
def load_model() -> None:
    global _model

    if not get_auth_token():
        raise RuntimeError("LOCAL_TRANSCRIPTION_TOKEN or token file must be configured")

    load_started_at = time.monotonic()
    _model = WhisperModel(
        MODEL_SIZE,
        device=DEVICE,
        compute_type=COMPUTE_TYPE,
        cpu_threads=CPU_THREADS,
        num_workers=1,
    )
    posthog_logger.info(
        "Transcription model loaded",
        extra={
            "whisper_model": MODEL_SIZE,
            "whisper_device": DEVICE,
            "whisper_compute_type": COMPUTE_TYPE,
            "load_ms": round((time.monotonic() - load_started_at) * 1000),
        },
    )


@app.on_event("shutdown")
def flush_posthog() -> None:
    if posthog_client is not None:
        try:
            posthog_client.flush()
        except Exception:
            logging.getLogger("uvicorn.error").warning("PostHog flush failed", exc_info=True)
    if posthog_logger_provider is not None:
        try:
            posthog_logger_provider.force_flush(5000)
        except Exception:
            logging.getLogger("uvicorn.error").warning("PostHog log flush failed", exc_info=True)


@app.get("/health")
def health():
    return {"status": "ok", "model_loaded": _model is not None}


@app.post("/transcribe")
async def transcribe(
    file: UploadFile = File(...),
    authorization: str | None = Header(default=None),
):
    expected = get_auth_token()
    supplied = authorization.removeprefix("Bearer ").strip() if authorization else ""

    if not expected or not secrets.compare_digest(supplied, expected):
        raise HTTPException(status_code=401, detail="Unauthorized")

    if _model is None:
        capture_transcription_failed("model_not_ready")
        raise HTTPException(status_code=503, detail="Transcription model is not ready")

    suffix = Path(file.filename or "").suffix.lower()
    if suffix not in ALLOWED_EXTENSIONS:
        capture_transcription_failed("unsupported_format")
        raise HTTPException(status_code=415, detail="Unsupported audio format")

    audio_bytes = await file.read(MAX_AUDIO_BYTES + 1)
    await file.close()

    if not audio_bytes:
        capture_transcription_failed("empty_audio")
        raise HTTPException(status_code=422, detail="Empty audio file")
    if len(audio_bytes) > MAX_AUDIO_BYTES:
        capture_transcription_failed("audio_too_large")
        raise HTTPException(status_code=413, detail="Audio file exceeds 25 MB")

    temp_path = None
    try:
        with tempfile.NamedTemporaryFile(prefix="daodes-voice-", suffix=suffix, delete=False) as temp:
            temp.write(audio_bytes)
            temp_path = temp.name

        # faster-whisper performs CPU-bound inference; serialize requests to
        # keep memory usage predictable on a single production server.
        def run_inference():
            with _model_lock:
                segments, info = _model.transcribe(
                    temp_path,
                    beam_size=5,
                    vad_filter=True,
                    condition_on_previous_text=False,
                )
                text = " ".join(segment.text.strip() for segment in segments).strip()
                return text, info.duration

        from starlette.concurrency import run_in_threadpool

        started_at = time.monotonic()
        transcript, audio_duration = await run_in_threadpool(run_inference)
        if not transcript:
            capture_transcription_failed("no_speech_detected")
            raise HTTPException(status_code=422, detail="No speech detected")

        posthog_logger.info(
            "Voice transcription completed",
            extra={
                "audio_format": suffix.lstrip("."),
                "audio_duration_seconds": audio_duration,
                "processing_ms": round((time.monotonic() - started_at) * 1000),
                "whisper_model": MODEL_SIZE,
            },
        )
        if posthog_client is not None:
            posthog_client.capture(
                "voice_message_transcribed",
                properties={
                    "audio_format": suffix.lstrip("."),
                    "audio_size_bytes": len(audio_bytes),
                    "audio_duration_seconds": audio_duration,
                    # Includes time spent waiting for the model lock.
                    "processing_ms": round((time.monotonic() - started_at) * 1000),
                    "whisper_model": MODEL_SIZE,
                },
            )

        return {"status": "success", "text": transcript}
    except HTTPException:
        raise
    except Exception as exc:
        # Do not log audio, transcript, or user content.
        # This becomes a 502 below, so the PostHog middleware never sees it.
        if posthog_client is not None:
            posthog_client.capture_exception(exc)
        capture_transcription_failed("inference_error")
        import logging
        logging.getLogger("uvicorn.error").exception(
            "DAODES voice transcription failed"
        )
        raise HTTPException(status_code=502, detail="Audio transcription failed")
    finally:
        if temp_path:
            try:
                os.unlink(temp_path)
            except OSError:
                pass
