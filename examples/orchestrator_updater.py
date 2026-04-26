#!/usr/bin/env python3
"""Safe deterministic auto-updater for NECROBOT orchestrator/server side."""

from __future__ import annotations

import hashlib
import json
import os
import re
import shutil
import sys
import urllib.parse
import urllib.request
import zipfile
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path

SEMVER_RE = re.compile(r"^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$")

PROJECT_ROOT = Path(__file__).resolve().parents[1]
VERSION_FILE = PROJECT_ROOT / "version.txt"
STAGING_ROOT = PROJECT_ROOT / "_update_tmp"

# Critical files explicitly requested for backup policy.
CRITICAL_FILES = {"necrobot.php", "config.php"}
PRESERVED_FILES = {"config.php"}


@dataclass
class Manifest:
    version: str
    url: str
    sha256: str


def log(message: str) -> None:
    ts = datetime.now(timezone.utc).isoformat(timespec="seconds")
    print(f"[{ts}] [updater] {message}")


def fail(message: str, code: int = 1) -> int:
    log(f"ERROR: {message}")
    return code


def parse_semver(value: str) -> tuple[int, int, int]:
    if not SEMVER_RE.fullmatch(value):
        raise ValueError(f"invalid semantic version: {value}")
    return tuple(int(x) for x in value.split("."))


def read_local_version() -> str:
    if not VERSION_FILE.exists():
        raise FileNotFoundError(f"missing version file: {VERSION_FILE}")
    version = VERSION_FILE.read_text(encoding="utf-8").strip()
    parse_semver(version)
    return version


def trusted_domains() -> set[str]:
    raw = os.getenv("UPDATER_TRUSTED_DOMAINS", "")
    domains = {d.strip().lower() for d in raw.split(",") if d.strip()}
    return domains


def is_trusted_url(url: str, allowed_domains: set[str]) -> bool:
    parsed = urllib.parse.urlparse(url)
    if parsed.scheme != "https" or not parsed.hostname:
        return False
    host = parsed.hostname.lower()
    return host in allowed_domains


def load_manifest(manifest_url: str, allowed_domains: set[str]) -> Manifest:
    if not is_trusted_url(manifest_url, allowed_domains):
        raise ValueError("manifest URL is not trusted")

    with urllib.request.urlopen(manifest_url, timeout=15) as resp:
        data = json.loads(resp.read().decode("utf-8"))

    version = str(data.get("version", "")).strip()
    url = str(data.get("url", "")).strip()
    sha256 = str(data.get("hash", "")).strip().lower()

    parse_semver(version)
    if not re.fullmatch(r"[0-9a-f]{64}", sha256):
        raise ValueError("manifest hash must be a 64-char lowercase sha256 hex digest")
    if not is_trusted_url(url, allowed_domains):
        raise ValueError("update package URL is not trusted")

    return Manifest(version=version, url=url, sha256=sha256)


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def download_file(url: str, destination: Path) -> None:
    with urllib.request.urlopen(url, timeout=30) as resp, destination.open("wb") as out:
        shutil.copyfileobj(resp, out)


def safe_extract(zip_path: Path, target_dir: Path) -> None:
    with zipfile.ZipFile(zip_path, "r") as zf:
        members = zf.infolist()
        if not members:
            raise RuntimeError("update archive is empty")

        for member in members:
            member_path = Path(member.filename)
            if member_path.is_absolute() or ".." in member_path.parts:
                raise RuntimeError(f"unsafe zip path detected: {member.filename}")

        zf.extractall(target_dir)


def iter_payload_files(staging_dir: Path) -> list[Path]:
    files = [p for p in staging_dir.rglob("*") if p.is_file()]
    if not files:
        raise RuntimeError("staging directory contains no files")
    return files


def backup_critical_files() -> None:
    for name in CRITICAL_FILES:
        src = PROJECT_ROOT / name
        if src.exists():
            backup = src.with_suffix(src.suffix + ".bak") if src.suffix else Path(f"{src}.bak")
            shutil.copy2(src, backup)
            log(f"backup created: {backup.name}")


def deploy_from_staging(staging_dir: Path) -> None:
    files = iter_payload_files(staging_dir)

    # Build deployment plan first.
    plan: list[tuple[Path, Path]] = []
    for src in files:
        rel = src.relative_to(staging_dir)
        target = PROJECT_ROOT / rel
        if rel.name in PRESERVED_FILES:
            log(f"preserved file skipped: {rel.as_posix()}")
            continue
        plan.append((src, target))

    if not plan:
        raise RuntimeError("nothing to deploy after preservation rules")

    # Apply deployment with rollback support for overwritten files.
    overwritten_backups: list[tuple[Path, Path]] = []
    try:
        for src, target in plan:
            target.parent.mkdir(parents=True, exist_ok=True)
            if target.exists():
                bak = target.with_suffix(target.suffix + ".preupdate.bak") if target.suffix else Path(f"{target}.preupdate.bak")
                shutil.copy2(target, bak)
                overwritten_backups.append((target, bak))
            shutil.copy2(src, target)
    except Exception:
        for target, bak in overwritten_backups:
            if bak.exists():
                shutil.copy2(bak, target)
        raise
    finally:
        for _, bak in overwritten_backups:
            if bak.exists():
                bak.unlink()


def write_local_version(version: str) -> None:
    VERSION_FILE.write_text(version + "\n", encoding="utf-8")


def cleanup(paths: list[Path]) -> None:
    for p in paths:
        if p.is_file():
            p.unlink(missing_ok=True)
        elif p.is_dir():
            shutil.rmtree(p, ignore_errors=True)


def run_update(manifest_url: str) -> int:
    allowed = trusted_domains()
    if not allowed:
        return fail("UPDATER_TRUSTED_DOMAINS is empty; refusing network update")

    log("version check started")
    local_version = read_local_version()
    log(f"local version: {local_version}")

    manifest = load_manifest(manifest_url, allowed)
    log(f"remote version: {manifest.version}")

    if parse_semver(manifest.version) <= parse_semver(local_version):
        log("no update available")
        return 0

    zip_file = PROJECT_ROOT / f"update-{manifest.version}.zip"
    staging_dir = STAGING_ROOT / manifest.version
    cleanup([zip_file, staging_dir])

    try:
        log(f"downloading package: {manifest.url}")
        download_file(manifest.url, zip_file)
        log(f"download complete: {zip_file.name}")

        digest = sha256_file(zip_file)
        if digest != manifest.sha256:
            zip_file.unlink(missing_ok=True)
            return fail("sha256 mismatch; update aborted")
        log("integrity verification passed")

        staging_dir.mkdir(parents=True, exist_ok=True)
        safe_extract(zip_file, staging_dir)
        log(f"extraction complete: {staging_dir}")

        backup_critical_files()
        deploy_from_staging(staging_dir)
        log("deployment complete")

        write_local_version(manifest.version)
        log(f"local version updated to {manifest.version}")

        cleanup([zip_file, staging_dir])
        log("cleanup complete")
        log("UPDATE APPLIED — restart required")
        return 0
    except Exception as err:
        log(f"update failed: {err}")
        cleanup([staging_dir])
        return 1


def main(argv: list[str]) -> int:
    if len(argv) != 2:
        print("Usage: python3 examples/orchestrator_updater.py <manifest_url>")
        return 2
    return run_update(argv[1])


if __name__ == "__main__":
    sys.exit(main(sys.argv))
