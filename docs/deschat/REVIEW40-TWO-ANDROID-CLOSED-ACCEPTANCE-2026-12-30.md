# DESChat Review40 — two-Android closed user acceptance plan

**Date:** 2026-12-30  
**Status:** PREPARATION DRAFT — no physical run performed  
**Scope:** two real Android devices, closed test environment, test identities only  
**S5 dependency:** S5 security cases remain BLOCKED until S5-B contract is jointly approved, implemented in an isolated environment, and independently tested.

## 1. Purpose

Provide one reproducible local user journey for two Android devices (A and B): install the exact candidate build, sign in, establish device identities, exchange and verify messages, restart/recover sessions, and verify device-bound session behavior after the S5 implementation gate is satisfied.

This document is a test protocol, not evidence that any scenario has passed. CI, emulator tests, source inspection and synthetic vectors do not replace the two-device physical run.

## 2. Entry gates

A run may start only when all applicable gates are met:

- [ ] Dесея and the owner agree the exact Review40 candidate scope and test environment.
- [ ] The APK is built from a pinned Git commit; record APK SHA-256, application ID, version name/code, ABI and signing-certificate SHA-256.
- [ ] The APK identity/signature is verified before installation. If package identity or signer is unexpected, STOP.
- [ ] Both Android devices are physically available, charged and connected to the agreed test network.
- [ ] Two disposable test identities and a test conversation are provisioned in the closed environment.
- [ ] Test accounts have no real contacts, private messages, production Seed phrases or valuable data.
- [ ] The owner-approved test scope, server endpoint and cleanup boundary are written down.
- [ ] No production account, token, route, database, device record or key is used or modified.
- [ ] For S5 cases only: approved Contract v1, isolated implementation build, Android/Go vectors, route allow-list, and independent automated acceptance are available.

If any gate is missing, mark the affected cases BLOCKED; do not improvise around it.

## 3. Device labels and evidence

Use labels **Device A** and **Device B** in all reports. Do not publish serial numbers, IMEI, phone numbers, personal account identifiers, raw tokens, QR secrets, Seed material, private keys, message bodies or full logs.

Record:
- device model and Android major/minor version (no hardware serial);
- app version, package ID, build commit, APK SHA-256 and signer fingerprint;
- test environment identifier (non-secret);
- UTC start/end time per case;
- PASS / FAIL / BLOCKED / NOT_RUN;
- sanitized error code and a short observation.

## 4. Review40 scenario matrix

### A. Install and first-run (01–08)

| ID | Scenario | Action | Expected result |
|---|---|---|---|
| R40-01 | Artifact identity | Verify APK hash, package ID, version and signer on the candidate artifact | All values match the approved build manifest |
| R40-02 | Install A | Install candidate on Device A | Installation succeeds without replacing unrelated apps or profiles |
| R40-03 | Install B | Install the same candidate on Device B | Same artifact identity is confirmed |
| R40-04 | First launch A | Launch app on A with network available | App opens without crash or blocking startup error |
| R40-05 | First launch B | Launch app on B | App opens without crash or blocking startup error |
| R40-06 | Permission handling | Grant only permissions needed for the test | App explains permission purpose; denial does not crash the app |
| R40-07 | Offline first launch | Launch once with network temporarily unavailable | Clear recoverable offline state; no false authenticated state |
| R40-08 | Reconnect | Restore network and retry | App recovers without reinstall or data clearing |

### B. Authentication and device identity (09–16)

| ID | Scenario | Action | Expected result |
|---|---|---|---|
| R40-09 | Test identity A | Sign in to test identity A on Device A | Authentication succeeds; no secret is shown in diagnostics |
| R40-10 | Test identity B | Sign in to test identity B on Device B | Authentication succeeds independently |
| R40-11 | Device registration A | Complete the approved device enrollment flow on A | A is listed as the expected test device |
| R40-12 | Device registration B | Complete the approved device enrollment flow on B | B is listed as the expected test device |
| R40-13 | Independent sessions | Verify both clients remain signed in | A and B sessions coexist; one does not silently replace the other |
| R40-14 | UI state | Navigate away and return to the authenticated area | Account/device state remains consistent |
| R40-15 | Invalid credentials | Attempt a controlled negative sign-in with disposable test data | Access is denied safely; no partial authenticated state |
| R40-16 | Explicit logout | Log out from A | A follows the documented logout behavior; B remains unaffected |

### C. Two-way messaging and content (17–26)

| ID | Scenario | Action | Expected result |
|---|---|---|---|
| R40-17 | A to B text | Send a unique synthetic message from A | B receives and decrypts the exact test message |
| R40-18 | B to A reply | Reply from B | A receives and decrypts the reply |
| R40-19 | Delivery state | Observe sent/delivered/read transitions | State changes are consistent with server/client protocol |
| R40-20 | Ordering | Send several numbered synthetic messages in sequence | Both devices display the agreed order without unexplained loss |
| R40-21 | Unicode | Send Cyrillic, emoji and mixed Unicode test text | Text renders identically; no corruption |
| R40-22 | Long message | Send a bounded long synthetic message | Message is accepted or rejected with clear limit feedback; no hang |
| R40-23 | Edit | Edit a disposable test message | Updated content and edit state synchronize |
| R40-24 | Delete | Delete a disposable test message | Deletion follows the documented chat policy on both devices |
| R40-25 | Attachment | Send a non-sensitive synthetic file | B downloads and opens the file; integrity/size are as expected |
| R40-26 | Media rendering | Send a supported test image/audio/video sample | Correct preview/playback or a clear unsupported-state message |

### D. Lifecycle, recovery and network resilience (27–34)

| ID | Scenario | Action | Expected result |
|---|---|---|---|
| R40-27 | App restart A | Force-stop and relaunch A normally | Session restores according to policy; no unexpected re-login |
| R40-28 | App restart B | Force-stop and relaunch B | Session restores independently |
| R40-29 | Device reboot A | Reboot A and open app | Session and permitted chat access recover safely |
| R40-30 | Device reboot B | Reboot B and open app | Session and permitted chat access recover safely |
| R40-31 | Short network loss | Disable network briefly during a test request, then reconnect | UI reports pending/failure accurately and recovers without duplicate message |
| R40-32 | Retry after uncertain response | Repeat an approved idempotent user action after a simulated lost response | No duplicate message or duplicate state mutation |
| R40-33 | Background/foreground | Background app, wait, return to it | No stale authenticated UI or lost navigation state |
| R40-34 | Session expiry | Use only the isolated test environment to exercise expiry and normal re-authentication | Expired session is rejected and recovery follows the documented flow |

### E. S5 device-bound session security (35–40) — gated

These cases MUST remain BLOCKED until the S5-B contract is jointly approved and implemented in a closed test environment. They must never be attempted against production as part of this preparation.

| ID | Scenario | Action | Expected result |
|---|---|---|---|
| R40-35 | Valid device proof | Complete the approved S5 challenge/signature flow on A | Only the intended token-device binding is established |
| R40-36 | Cross-device token substitution | In the isolated test harness, attempt to use A's token from B without B's binding | Protected opt-in route denies access; legacy routes remain as specified |
| R40-37 | Replay | Replay a previously consumed proof/challenge | Server rejects replay; no second binding is created |
| R40-38 | Revocation | Revoke the disposable test binding/device using the approved test flow | Protected routes deny the revoked binding; unrelated device/session behavior follows contract |
| R40-39 | Lost-response retry | Simulate response loss after successful bind commit and retry with same idempotency key | Stable idempotent outcome; no duplicate binding |
| R40-40 | Legacy compatibility | Use an explicitly legacy test token on a route outside the approved S5 allow-list | Existing behavior remains unchanged; no global enforcement regression |

## 5. Execution order

1. Confirm all entry gates and record the exact artifact manifest.
2. Run R40-01 through R40-08 on both devices.
3. Run R40-09 through R40-16 using only disposable test identities.
4. Run R40-17 through R40-26 with synthetic messages and files.
5. Run R40-27 through R40-34, preserving evidence of session continuity and recovery.
6. Keep R40-35 through R40-40 BLOCKED until the S5 gate is independently satisfied.
7. Dесея reviews the evidence and classifies every case. A case is not PASS without direct evidence from the named physical device(s).

## 6. Stop conditions

Stop the affected test immediately if:
- APK package/signature/hash differs from the approved manifest;
- an account, device, key, token or endpoint is not confirmed as test-only;
- the app unexpectedly targets production or a production identity appears;
- a test risks deleting data, revoking a real device, rotating real chat keys or invalidating a real session;
- private cryptographic material or message content appears in logs;
- a crash, data loss, cross-account disclosure or unexpected authorization success occurs.

Preserve sanitized evidence and report the case as FAIL or BLOCKED. Do not retry destructive or security-sensitive cases without a new approved scope.

## 7. Acceptance and reporting

Review40 physical acceptance requires:
- all mandatory cases in sections A–D completed on the two actual Android devices;
- no unresolved critical/high security or data-loss failure;
- every case has a status and sanitized evidence reference;
- independent review by Dесея;
- S5 cases separately accepted only after their own contract, implementation, vector and isolated-server gates pass.

Report format:

`Review40 / date UTC / artifact commit + APK SHA-256 / Device A + Device B (model + Android version) / case ID / status / sanitized evidence / blocker or next step`

A build, CI result, emulator run, JVM/Node vector test or local mock does not count as physical Review40 acceptance.

---

**Current disposition:** prepared test plan only. No APK was installed, no physical device was accessed, no user session was tested, and all 40 cases remain NOT_RUN until a properly scoped physical session.
