export async function acquireCallMedia(mediaDevices, withVideo) {
    const constraints = {
        audio: true,
        video: withVideo ? { width: { ideal: 1280 }, height: { ideal: 720 } } : false,
    };

    try {
        return {
            stream: await mediaDevices.getUserMedia(constraints),
            videoUnavailable: false,
        };
    } catch (error) {
        if (!withVideo) throw error;

        // Keep the call alive when the peer has no camera or the camera cannot be opened.
        return {
            stream: await mediaDevices.getUserMedia({ audio: true, video: false }),
            videoUnavailable: true,
        };
    }
}
