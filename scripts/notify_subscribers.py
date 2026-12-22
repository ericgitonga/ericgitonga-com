#!/usr/bin/env python3
"""Manage self-hosted blog subscribers & send new-post email notifications.

Talks to the authenticated endpoints on ericgitonga.com:
  - POST /api/blog/admin/import
  - POST /api/blog/admin/notify

Reads BLOG_ADMIN_TOKEN from environment or ~/.config/ericgitonga/blog_admin.env.

Examples:
  # Preview Substack CSV import (never prints email addresses)
  python3 scripts/notify_subscribers.py --import-csv /path/to/email_list.ericgitonga.csv --dry-run

  # Import active Substack subscribers to production
  python3 scripts/notify_subscribers.py --import-csv /path/to/email_list.ericgitonga.csv

  # Preview a post notification
  python3 scripts/notify_subscribers.py prompting-like-a-boss --dry-run

  # Send yourself a test email first
  python3 scripts/notify_subscribers.py prompting-like-a-boss --test you@example.com

  # Send to all active subscribers (asks confirmation unless --yes)
  python3 scripts/notify_subscribers.py prompting-like-a-boss --send
"""
from __future__ import annotations

import argparse
import csv
import getpass
import json
import os
import sys
import urllib.error
import urllib.request
from pathlib import Path

CONFIG_PATH = Path.home() / ".config" / "ericgitonga" / "blog_admin.env"
DEFAULT_BASE_URL = "https://ericgitonga.com"


def load_token() -> str:
    token = os.environ.get("BLOG_ADMIN_TOKEN", "").strip()
    if token:
        return token
    if CONFIG_PATH.is_file():
        for raw in CONFIG_PATH.read_text(encoding="utf-8", errors="ignore").splitlines():
            line = raw.strip()
            if line.startswith("BLOG_ADMIN_TOKEN="):
                val = line.split("=", 1)[1].strip().strip('"').strip("'")
                if val:
                    return val
    return ""


def require_token() -> str:
    token = load_token()
    if token:
        return token
    if sys.stdin.isatty():
        token = getpass.getpass("Enter BLOG_ADMIN_TOKEN (will not be echoed): ").strip()
        if token:
            save = input(f"Save token to {CONFIG_PATH} (mode 0600)? [y/N]: ").strip().lower()
            if save == "y":
                CONFIG_PATH.parent.mkdir(parents=True, exist_ok=True)
                CONFIG_PATH.write_text(f"BLOG_ADMIN_TOKEN={token}\n", encoding="utf-8")
                os.chmod(CONFIG_PATH, 0o600)
                print(f"Saved token to {CONFIG_PATH} (mode 0600).")
            return token
    raise SystemExit(
        f"Missing BLOG_ADMIN_TOKEN. Set it in env or {CONFIG_PATH} (must match /ericgitonga.com/www/.env)."
    )


def post_json(base_url: str, path: str, payload: dict, token: str) -> tuple[int, dict]:
    url = base_url.rstrip("/") + path
    body = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(
        url,
        data=body,
        method="POST",
        headers={
            "Authorization": f"Bearer {token}",
            "Content-Type": "application/json",
            "Accept": "application/json",
            "User-Agent": "EricGitongaBlogCLI/1.0",
        },
    )
    try:
        with urllib.request.urlopen(req, timeout=60) as resp:
            raw = resp.read().decode("utf-8", errors="replace")
            return resp.status, json.loads(raw)
    except urllib.error.HTTPError as exc:
        raw = exc.read().decode("utf-8", errors="replace")
        try:
            data = json.loads(raw)
        except Exception:
            data = {"success": False, "error": raw[:300]}
        return exc.code, data


def parse_csv_rows(csv_path: Path) -> tuple[list[dict], int]:
    if not csv_path.is_file():
        raise SystemExit(f"CSV file not found: {csv_path}")
    rows: list[dict] = []
    disabled = 0
    with csv_path.open(newline="", encoding="utf-8-sig") as fh:
        reader = csv.DictReader(fh)
        for row in reader:
            email = (row.get("email") or "").strip()
            if not email:
                continue
            dis_raw = (row.get("email_disabled") or "").strip().lower()
            if dis_raw in ("true", "1", "yes"):
                disabled += 1
            rows.append(
                {
                    "email": email,
                    "email_disabled": dis_raw,
                    "created_at": (row.get("created_at") or "").strip(),
                }
            )
    return rows, disabled


def main() -> None:
    parser = argparse.ArgumentParser(description="Import blog subscribers or send post notifications.")
    parser.add_argument("slug", nargs="?", help="Blog post slug to notify subscribers about")
    parser.add_argument("--import-csv", type=Path, help="Path to Substack email_list CSV export")
    parser.add_argument("--base-url", default=DEFAULT_BASE_URL, help=f"Site base URL (default: {DEFAULT_BASE_URL})")
    parser.add_argument("--dry-run", action="store_true", help="Preview action without modifying or emailing")
    parser.add_argument("--test", metavar="EMAIL", help="Send a single [TEST] email to EMAIL")
    parser.add_argument("--send", action="store_true", help="Send live notification to all active subscribers")
    parser.add_argument("--force", action="store_true", help="Allow re-sending a post already logged in blog_dispatch_log")
    parser.add_argument("--yes", action="store_true", help="Skip interactive confirmation for --send")
    args = parser.parse_args()

    if args.import_csv:
        rows, disabled = parse_csv_rows(args.import_csv)
        print(f"Parsed {len(rows)} row(s) from {args.import_csv.name} ({disabled} marked email_disabled; eligible: {len(rows) - disabled}).")
        if args.dry_run:
            print("Dry run complete — no request sent.")
            return
        token = require_token()
        code, data = post_json(args.base_url, "/api/blog/admin/import", {"subscribers": rows}, token)
        print(f"HTTP {code}: {json.dumps(data, indent=2)}")
        if code != 200 or not data.get("success"):
            raise SystemExit(1)
        return

    if not args.slug:
        parser.error("Provide a post <slug> or --import-csv <path>.")

    mode = "dry-run"
    if args.test:
        mode = "test"
    elif args.send:
        mode = "send"

    token = require_token()

    if mode == "send" and not args.yes:
        _, preview = post_json(
            args.base_url,
            "/api/blog/admin/notify",
            {"slug": args.slug, "mode": "dry-run"},
            token,
        )
        if not preview.get("success"):
            raise SystemExit(f"Dry-run failed: {preview.get('error')}")
        count = preview.get("recipient_count", 0)
        already = preview.get("already_dispatched", False)
        print(f"About to email '{preview.get('title')}' ({args.slug}) to {count} active subscriber(s) via {args.base_url}.")
        if already and not args.force:
            raise SystemExit("This post was already dispatched. Pass --force to re-send.")
        confirm = input("Proceed with live send? [y/N]: ").strip().lower()
        if confirm != "y":
            print("Cancelled.")
            return

    payload: dict = {"slug": args.slug, "mode": mode, "force": bool(args.force)}
    if args.test:
        payload["test_email"] = args.test
    code, data = post_json(args.base_url, "/api/blog/admin/notify", payload, token)
    print(f"HTTP {code}: {json.dumps(data, indent=2)}")
    if code != 200 or not data.get("success"):
        raise SystemExit(1)


if __name__ == "__main__":
    main()
