# NECROBOT — IRC AI Bot

NECROBOT is a lightweight IRC AI integration based on a strict client-first architecture.

## Architecture

Client-first model:

mIRC (UI + triggers) -> TCP orchestrator -> AI provider(s) -> mIRC

Responsibilities:
- mIRC: trigger handling, lightweight validation, response rendering
- Orchestrator: routing, mode policy, provider fallback, safety, output cleanup
- Provider: language generation

## Protocol

Line-based TCP protocol between mIRC and orchestrator:

Request:
`CID|TARGET|NICK|MODE|PROMPT`

Response:
`CID|OK|TEXT`
`CID|ERR|MESSAGE`

## Repository Layout

- `docs/client-first-architecture.md` — architecture and operational guidance
- `examples/mirc_client_first_example.mrc` — strict client-side mIRC script
- `examples/orchestrator_server.py` — async orchestrator reference implementation
- `examples/orchestrator_config.example.json` — multi-provider config example

## Quick Start

1. Configure providers:
```bash
export ORCH_PROVIDERS="$(cat examples/orchestrator_config.example.json)"
```

2. Run the orchestrator:
```bash
python3 examples/orchestrator_server.py
```

3. Load `examples/mirc_client_first_example.mrc` in mIRC.

4. In IRC:
- `!mode coder`
- `!ai explain tcp backpressure`

## Usage Notes

- Bot replies only on `!ai <text>` or direct mention `BotNick: <text>`.
- Mode resolution priority: user mode -> channel mode -> default `neutral`.
- Output is plain text and split for IRC safety (~350 chars per message).

## License

MIT (see `LICENSE`).


## Safe Auto-Updater (server side)

A strict updater is provided for orchestrator/server deployments:

- `examples/orchestrator_updater.py`
- `examples/update_manifest.example.json`
- `version.txt`

Key safety guarantees:
- semantic version checks (`MAJOR.MINOR.PATCH`)
- trusted-domain enforcement (`UPDATER_TRUSTED_DOMAINS`)
- SHA256 package verification
- staging extraction in `_update_tmp/<version>`
- critical backups (`necrobot.php.bak`, `config.php.bak` when files exist)
- `config.php` preservation (never overwritten automatically)
- cleanup on success and explicit restart notice

Example:
```bash
export UPDATER_TRUSTED_DOMAINS="trusted-domain.example"
python3 examples/orchestrator_updater.py https://trusted-domain.example/necrobot/manifest.json
```
