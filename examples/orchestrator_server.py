#!/usr/bin/env python3
"""NECROBOT orchestrator (reference implementation).

Client-first pipeline:
mIRC -> TCP socket -> orchestrator -> AI provider -> mIRC

Line protocol:
  REQUEST  CID|TARGET|NICK|MODE|PROMPT
  RESPONSE CID|OK|TEXT
           CID|ERR|MESSAGE
"""

from __future__ import annotations

import asyncio
import json
import os
import re
import time
import urllib.error
import urllib.request
from collections import defaultdict, deque
from dataclasses import dataclass
from typing import Deque

HOST = os.getenv("ORCH_HOST", "127.0.0.1")
PORT = int(os.getenv("ORCH_PORT", "5051"))

MAX_PROMPT = 700
MAX_REPLY = 350
REQUEST_TIMEOUT = float(os.getenv("ORCH_TIMEOUT", "12"))

MODES = {
    "neutral": "You are an IRC assistant. Keep replies short, clear, and minimal. Plain text only.",
    "friendly": "You are friendly and helpful. Keep replies short, warm, and IRC-safe. Plain text only.",
    "sarcastic": "You are witty and sarcastic but never offensive. Keep replies short and IRC-safe.",
    "dark": "You use dry, slightly edgy humor in a controlled way. Keep it concise and safe.",
    "euphoric": "You are energetic and enthusiastic, but concise and readable for IRC.",
    "coder": "You are technical and pragmatic with dry dev humor. Keep replies short and practical.",
    "chaos": "You are playful and unpredictable, but always readable, safe, and concise.",
}

# Providers can be declared via JSON in ORCH_PROVIDERS.
# Example:
# [{"name":"provider1","url":"https://.../chat/completions","key":"...","model":"..."}]
PROVIDERS = json.loads(os.getenv("ORCH_PROVIDERS", "[]"))


@dataclass
class MsgCtx:
    cid: str
    target: str
    nick: str
    mode: str
    prompt: str


MEMORY: dict[tuple[str, str], Deque[str]] = defaultdict(lambda: deque(maxlen=6))
LAST_REQ_TS: dict[tuple[str, str], float] = {}


def sanitize_text(text: str) -> str:
    text = re.sub(r"[^\x20-\x7E]", " ", text)
    text = text.replace("|", "/")
    text = re.sub(r"\s+", " ", text).strip()
    return text


def sanitize_mode(mode: str) -> str:
    mode = (mode or "neutral").lower().strip()
    return mode if mode in MODES else "neutral"


def safe_reply(text: str) -> str:
    text = sanitize_text(text)
    if text.startswith("{") or text.startswith("["):
        text = "Invalid provider response."
    if not text:
        text = "No response available."
    return text[:MAX_REPLY]


def parse_request(line: str) -> MsgCtx:
    parts = line.split("|", 4)
    if len(parts) != 5:
        raise ValueError("bad format")
    cid, target, nick, mode, prompt = [sanitize_text(p) for p in parts]
    if not cid or not target or not nick or not prompt:
        raise ValueError("missing fields")
    if len(prompt) > MAX_PROMPT:
        raise ValueError("prompt too long")
    mode = sanitize_mode(mode)
    return MsgCtx(cid=cid, target=target, nick=nick, mode=mode, prompt=prompt)


def build_messages(ctx: MsgCtx) -> list[dict[str, str]]:
    key = (ctx.target, ctx.nick)
    history = list(MEMORY[key])
    system = MODES[ctx.mode] + " No markdown. No long paragraphs. Keep within IRC constraints."
    msgs = [{"role": "system", "content": system}]
    for h in history:
        msgs.append({"role": "user", "content": h})
    msgs.append({"role": "user", "content": ctx.prompt})
    return msgs


def call_provider(provider: dict, messages: list[dict[str, str]]) -> str:
    payload = {
        "model": provider["model"],
        "messages": messages,
        "temperature": 0.5,
    }
    data = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(
        provider["url"],
        data=data,
        headers={
            "Content-Type": "application/json",
            "Authorization": f"Bearer {provider['key']}",
        },
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=REQUEST_TIMEOUT) as resp:
        body = json.loads(resp.read().decode("utf-8", errors="ignore"))
    return body["choices"][0]["message"]["content"]


def ai_response(ctx: MsgCtx) -> str:
    messages = build_messages(ctx)

    # deterministic fallback if providers are not configured
    if not PROVIDERS:
        return f"[{ctx.mode}] {ctx.nick}: {ctx.prompt[:220]}"

    last_err = None
    for p in PROVIDERS:
        try:
            return call_provider(p, messages)
        except (KeyError, urllib.error.URLError, urllib.error.HTTPError, TimeoutError, ValueError) as err:
            last_err = err
            continue

    raise RuntimeError(f"all providers failed: {last_err}")


def update_memory(ctx: MsgCtx) -> None:
    MEMORY[(ctx.target, ctx.nick)].append(ctx.prompt)


async def process_line(line: str) -> str:
    ctx = parse_request(line)

    # light anti-flood guard server-side
    key = (ctx.target, ctx.nick)
    now = time.time()
    prev = LAST_REQ_TS.get(key, 0.0)
    LAST_REQ_TS[key] = now
    if now - prev < 1.0:
        return f"{ctx.cid}|ERR|too many requests"

    text = await asyncio.to_thread(ai_response, ctx)
    text = safe_reply(text)
    update_memory(ctx)
    return f"{ctx.cid}|OK|{text}"


async def handle_client(reader: asyncio.StreamReader, writer: asyncio.StreamWriter) -> None:
    try:
        raw = await asyncio.wait_for(reader.readline(), timeout=REQUEST_TIMEOUT)
        if not raw:
            return
        line = raw.decode("utf-8", errors="ignore").strip()
        try:
            out = await process_line(line)
        except Exception as err:
            cid = sanitize_text(line.split("|", 1)[0]) or "0"
            out = f"{cid}|ERR|{safe_reply(str(err))}"

        writer.write((out + "\n").encode("utf-8"))
        await writer.drain()
    finally:
        writer.close()
        await writer.wait_closed()


async def main() -> None:
    server = await asyncio.start_server(handle_client, HOST, PORT)
    addrs = ", ".join(str(s.getsockname()) for s in server.sockets or [])
    print(f"[orchestrator] listening on {addrs}")
    async with server:
        await server.serve_forever()


if __name__ == "__main__":
    asyncio.run(main())
