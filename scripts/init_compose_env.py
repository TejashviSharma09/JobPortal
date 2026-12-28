#!/usr/bin/env python3
"""Create the local Compose environment with unique secrets, without overwriting it."""
import base64
import os
from pathlib import Path
import secrets

ROOT = Path(__file__).resolve().parents[1]
target = ROOT / ".env.compose"
template = ROOT / ".env.compose.example"
generated = {
    "APP_KEY": "base64:" + base64.b64encode(secrets.token_bytes(32)).decode("ascii"),
    "DB_PASSWORD": secrets.token_hex(32),
    "MYSQL_ROOT_PASSWORD": secrets.token_hex(32),
    "REDIS_QUEUE_PASSWORD": secrets.token_hex(32),
    "REDIS_CACHE_PASSWORD": secrets.token_hex(32),
    "REVERB_APP_KEY": secrets.token_hex(16),
    "REVERB_APP_SECRET": secrets.token_hex(32),
}
lines = []
for line in template.read_text(encoding="utf-8").splitlines():
    key, separator, _ = line.partition("=")
    lines.append(f"{key}={generated[key]}" if separator and key in generated else line)
try:
    fd = os.open(target, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
except FileExistsError:
    raise SystemExit(".env.compose already exists; preserving its values.")
with os.fdopen(fd, "w", encoding="utf-8") as out:
    out.write("\n".join(lines) + "\n")
print("Created .env.compose with new local-only secrets (mode 0600).")
