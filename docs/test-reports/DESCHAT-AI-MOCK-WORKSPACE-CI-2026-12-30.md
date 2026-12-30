# DESChat AI mock workspace — CI test record

**Recorded:** 2026-12-30  
**Tested source commit:** `cbe5304f9add9b609dcc497a84103987d96a8c9c`  
**PR:** [#249](https://github.com/sergeniyrus/daodes-space/pull/249)  
**Scope:** isolated local-only DES AI mock workspace; no provider/network/runtime integration.

## Latest CI verification

The latest PR head `4e4f9d0d8c9b9dd77dd7417205aa3371b0798c15` completed all four required checks successfully on 2026-12-30:

| Check | Result | Workflow run |
|---|---|---|
| `messenger-quality` | SUCCESS | [52782996346](https://github.com/sergeniyrus/daodes-space/actions/runs/52782996346) |
| `verify` | SUCCESS | [52782996592](https://github.com/sergeniyrus/daodes-space/actions/runs/52782996592) |
| `php-quality` | SUCCESS | [52782996234](https://github.com/sergeniyrus/daodes-space/actions/runs/52782996234) |
| `mobile-api` | SUCCESS | [52782996221](https://github.com/sergeniyrus/daodes-space/actions/runs/52782996221) |

The latest Messenger quality job also passed PHP syntax, versioned Messenger route verification, frontend and mobile dependency installation, DESChat mobile TypeScript and cryptography checks, Seed v2 cryptography tests, JavaScript syntax, frontend build, Messenger feature tests, Firebase data-only call-push TTL verification, primary QR lifecycle tests and sanitized-log upload.

The latest source added focus management (initial focus, Tab/Shift+Tab trapping, Escape close and focus return), dialog description semantics, submission-time input locking and regression coverage for stale completion after cancellation and dialog accessibility. The latest CI run validates the exact head above. The exact suite counts below remain tied to the earlier commit named in each section; they are not represented as rerun totals for the latest head.

## Exact test output — earlier measured commit

**Source:** `cbe5304f9add9b609dcc497a84103987d96a8c9c`

| Suite | Result |
|---|---:|
| Node `tests-js/*.test.js` | 25 passed, 0 failed |
| DES AI-specific state/privacy tests included above | 7 passed, 0 failed |
| DESChat mobile cryptography | 33 passed, 0 failed |
| Messenger feature tests | 135 passed, 713 assertions |
| Firebase messaging unit tests | 3 passed, 6 assertions |
| Primary QR login lifecycle | 11 passed, 94 assertions |

Laravel test groups above total 149 tests and 813 assertions. These are CI results, not physical-device acceptance.

## Sanitized Messenger test log artifact

- Workflow run: [52770150253](https://github.com/sergeniyrus/daodes-space/actions/runs/52770150253)
- Artifact: `messenger-test-report-52770150253`
- Artifact SHA-256: `e1053d639c7c870308b3222d8fdba4f92254ac0d06fd235bc9af7d0171ed1d7d`
- Extracted `messenger-tests.log` SHA-256: `4e8b97a89a8c12dd19012c03e47095010cbbb60339a93ae7553ad2efa56a03c4`
- The artifact was downloaded and its ZIP contents and log digest were independently checked.

The log records 135 Messenger feature tests (713 assertions), 3 Firebase unit tests (6 assertions) and 11 primary QR lifecycle tests (94 assertions).

## DES AI test coverage

The seven DES AI-specific tests in the earlier measured commit verify:
1. initial state is closed with empty context;
2. context appears only after explicit user input;
3. empty prompt cannot be submitted;
4. completion is accepted only after submit;
5. closing clears in-memory prompt/context/response;
6. clear removes content without closing the workspace;
7. the UI uses text rendering and contains no `innerHTML`, `localStorage`, `indexedDB` or `fetch(` usage.

Two additional regression tests were added after that measured commit: stale completion after cancellation is ignored, and dialog accessibility/input locking are enforced while submitting. They are included in the latest successful CI head; no new exact Node test total is claimed here.

## Remaining verification boundary

- No browser visual/manual acceptance has been performed.
- No physical Android acceptance has been performed.
- No local model or external provider was launched.
- No server route, database, AI transcript persistence, patch queue or production state was changed.

**Disposition:** latest PR head CI PASS (4/4). Earlier exact suite totals are retained with their source commit. The PR remains Draft and the feature is not product-accepted.

## Follow-up verification — focus policy correction

**Latest tested PR head:** `cfa37d35648b786b9ea998ca750e796d2403dcdf`  
**Verification date:** 2026-12-30  
**Result:** all four required checks SUCCESS (4/4).

| Check | Result | Workflow run |
|---|---|---|
| `php-quality` | SUCCESS | [52789542104](https://github.com/sergeniyrus/daodes-space/actions/runs/52789542104) |
| `messenger-quality` | SUCCESS | [52789542175](https://github.com/sergeniyrus/daodes-space/actions/runs/52789542175) |
| `mobile-api` | SUCCESS | [52789542101](https://github.com/sergeniyrus/daodes-space/actions/runs/52789542101) |
| `verify` | SUCCESS | [52789542121](https://github.com/sergeniyrus/daodes-space/actions/runs/52789542121) |

The follow-up corrects the workspace-open focus target: initial focus is placed on the non-editable Close control rather than the editable prompt, preventing an automatic mobile keyboard opening. The regression test requires `close.focus({ preventScroll: true })` and rejects programmatic prompt focus on open. The matching architecture acceptance criterion is recorded in PR #248.

All steps in the four jobs completed successfully. In particular, frontend dependency installation and frontend builds completed; Messenger quality also completed mobile TypeScript/cryptography, Seed v2 cryptography, Messenger feature, Firebase push TTL and QR lifecycle checks. This report does not claim a new exact aggregate test count for this head; exact suite counts above remain tied to their explicitly recorded earlier source commit.

The PR remains Draft. Browser visual/manual acceptance and physical Android acceptance remain NOT_RUN; no provider/model, production route, database or production state was touched.
