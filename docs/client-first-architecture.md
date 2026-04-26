# Client-First Architecture (mIRC + Orchestrator + AI Service)

## Goal

Keep the IRC client minimal and deterministic while delegating AI behavior and provider logic to the orchestrator.

Pipeline:

mIRC -> TCP socket -> orchestrator -> AI provider -> mIRC

## Responsibilities

### mIRC client

- Capture explicit triggers only (`!ai` or direct mention)
- Send protocol payload to orchestrator
- Render short plain-text replies in IRC
- Enforce lightweight local safety:
  - timeout handling
  - per-user rate limiting
  - per-channel cooldown
  - deduplication of repeated prompts
  - single pending request per user+channel
  - input sanitization

mIRC must not contain provider logic, model routing, or deep AI parsing.

### Orchestrator

- Parse and validate protocol frames
- Resolve mode and map mode -> system prompt
- Call AI providers via HTTP
- Apply fallback across multiple providers
- Enforce safety and output cleanliness
- Return `OK` or `ERR` frames to client

### AI providers

- Generate model responses
- Remain fully abstracted behind orchestrator

## Wire Protocol

Request:
`CID|TARGET|NICK|MODE|PROMPT`

Response:
`CID|OK|TEXT`
`CID|ERR|MESSAGE`

Constraints:
- Text only
- No raw JSON returned to IRC
- IRC-safe length (recommended ~350 chars per message)

## Mode System

Supported modes:
- `neutral` (default)
- `friendly`
- `sarcastic`
- `dark`
- `euphoric`
- `coder`
- `chaos`

Mode resolution priority:
1. user-specific mode
2. channel mode
3. default mode (`neutral`)

If mode is invalid, fallback to `neutral`.

## Safety Policy

Minimum safeguards:
- Trigger-only responses (never unsolicited)
- Flood prevention and anti-spam controls
- Plain-text output only
- Truncation/splitting for IRC limits
- Timeout and proper socket cleanup

## Reference Files in This Repository

- `examples/mirc_client_first_example.mrc`
- `examples/orchestrator_server.py`
- `examples/orchestrator_config.example.json`

## Quick Start

```bash
export ORCH_PROVIDERS="$(cat examples/orchestrator_config.example.json)"
python3 examples/orchestrator_server.py
```

Then load the mIRC example script and test with:
- `!mode friendly`
- `!ai hello there`



## Safe Auto-Updater (Orchestrator Side)

Reference updater:
- `examples/orchestrator_updater.py`
- `examples/update_manifest.example.json`
- `version.txt`

Manifest format:
```json
{
  "version": "1.2.0",
  "url": "https://trusted-domain.example/necrobot/update-1.2.0.zip",
  "hash": "<sha256>"
}
```

Updater safety flow:
1. Check local `version.txt` and remote semantic version.
2. Download `update-<version>.zip` from trusted domain only.
3. Verify SHA256.
4. Extract to `_update_tmp/<version>`.
5. Backup critical files (`necrobot.php`, `config.php`) as `.bak` when present.
6. Deploy from staging (preserve `config.php`).
7. Cleanup archive and staging directory.
8. Log: `UPDATE APPLIED — restart required`.

On any failure, update is aborted and existing system remains intact.
