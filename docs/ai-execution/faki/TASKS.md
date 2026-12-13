# FAKI — Task Register

Status values: `TODO`, `IN_PROGRESS`, `BLOCKED`, `DONE`, `VERIFIED`.

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| F-001 | Verify official repository and write access | VERIFIED | `moeinmehrabanstarboy/lenya-ci-public` |
| F-002 | Verify development base and branch governance | VERIFIED | Base `15092388a9464a4b58dc6d9e97e67c75087ace08`; exact repo/scope registered |
| F-003 | Create FAKI branch and preserve history | VERIFIED | `feature/lenya-ai-experience-faki` retained after merge |
| F-004 | Review merged Juliet work and reuse existing AI architecture | VERIFIED | PR #132; old Juliet branch and reference retained |
| F-005 | Preserve exact original reference asset and checksum | VERIFIED | Byte-identical copy under FAKI reference folder |
| F-006 | Update FAKI assistant identity while preserving Lenya brand | VERIFIED | Header, greeting, voice status, message labels and accessibility names |
| F-007 | Preserve all three conversation modes | VERIFIED | Text Chat, Voice Message and Live Voice |
| F-008 | Keep visible transcripts/reply text hidden in audio modes | VERIFIED | Frontend contracts, browser and private-audio validation |
| F-009 | Central bubble reflects actual assistant response in text mode | VERIFIED | UI contract and visual/browser check |
| F-010 | Add FAKI frontend and responsive browser tests | VERIFIED | Dedicated tests; 11/11 real browser scenarios passed |
| F-011 | Add FAKI CI and visual-regression workflow | VERIFIED | Dedicated workflow successful |
| F-012 | Match approved reference geometry | VERIFIED | SSIM 0.99014 ≥0.98 at 1680×936 / DPR 1 |
| F-013 | Fix Persian WebSocket final ASR | VERIFIED | VAD enabled for final decode; HTTP WER 0.105, WS WER 0.333 |
| F-014 | Validate ASR/TTS overlap and replay/disconnect behavior | VERIFIED | overlap, replay rejection and disconnect/reconnect passed |
| F-015 | Validate real SSE/API and history persistence | VERIFIED | Real browser-to-Laravel API lifecycle passed |
| F-016 | Validate action/form Preview→Approval→Execute | VERIFIED | Real browser lifecycle passed |
| F-017 | Validate MySQL 8.4 voice persistence and owner access | VERIFIED | Dedicated FAKI MySQL and private voice jobs passed |
| F-018 | Integrate automatic business-resource code generation | VERIFIED | Normal sync merge; generated `BR-<digits>` asserted, manual input removed |
| F-019 | Complete frontend, TypeScript, formatter, SQLite and contracts | VERIFIED | FAKI workflow 49166625249; full suite 49166626480 |
| F-020 | Complete full MySQL 8.4 suite and migrations rollback/reapply | VERIFIED | PR run 49166625144 and post-merge run 49167670248 |
| F-021 | Complete Assistant 1/2/3/4, Juliet and payment regressions | VERIFIED | Runs 49166625175, 49166625176, 49166625147, 49166625578, 49166625240, 49166625127, 49166625146 |
| F-022 | Complete independent dependency security audit | VERIFIED | PR run 49167357729; post-merge run 49167670244 |
| F-023 | Merge FAKI PR into development | VERIFIED | PR #137; merge commit `e6ec2f60c19c7546f17c016b5f8a0eec0c640281` |
| F-024 | Verify post-merge CI on the merge commit | VERIFIED | Runs 49167670210, 49167670218, 49167670215, 49167670230, 49167670244, 49167670248 all success |
| F-025 | Keep main untouched and preserve feature history | VERIFIED | Main SHA unchanged; FAKI/JULIET branches retained |
| F-026 | Owner-side Windows/WAMP, microphone, Ollama/Qwen, RAG and hardware acceptance | IN_PROGRESS | Requires owner's local environment; not verifiable from hosted CI |
| F-027 | Final release approval and main integration | TODO | Blocked until owner acceptance and explicit release approval |
