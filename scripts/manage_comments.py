#!/usr/bin/env python3
"""Manage self-hosted blog comments & trusted commenters on ericgitonga.com.

Talks to the authenticated endpoints:
  - POST /api/blog/admin/comments/list
  - POST /api/blog/admin/comments/moderate
  - POST /api/blog/admin/comments/reply

Reads BLOG_ADMIN_TOKEN from environment or ~/.config/ericgitonga/blog_admin.env.

Examples:
  # List pending comments
  python3 scripts/manage_comments.py --list

  # List approved comments on one post
  python3 scripts/manage_comments.py --list --status approved --slug welcome

  # List trusted / revoked commenter emails
  python3 scripts/manage_comments.py --commenters --status approved

  # Moderate a comment by ID
  python3 scripts/manage_comments.py --approve 42
  python3 scripts/manage_comments.py --approve-once 42
  python3 scripts/manage_comments.py --reject 42
  python3 scripts/manage_comments.py --revoke-comment 42

  # Revoke or restore auto-approval for an email address
  python3 scripts/manage_comments.py --revoke-email reader@example.com
  python3 scripts/manage_comments.py --trust-email reader@example.com

  # Post an Author reply (nested under parent comment ID if given)
  python3 scripts/manage_comments.py --reply welcome --parent 42 --body "Thanks for stopping by!"
"""
from __future__ import annotations

import argparse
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


def main() -> int:
    parser = argparse.ArgumentParser(description="Manage blog comments on ericgitonga.com.")
    parser.add_argument("--base-url", default=DEFAULT_BASE_URL, help="Site base URL (default: https://ericgitonga.com)")
    parser.add_argument("--list", action="store_true", help="List comments")
    parser.add_argument("--commenters", action="store_true", help="List commenter email trust records")
    parser.add_argument("--status", default="pending", choices=["pending", "approved", "rejected", "revoked", "all"])
    parser.add_argument("--slug", default="", help="Filter comments by post slug")
    parser.add_argument("--limit", type=int, default=50)

    parser.add_argument("--approve", type=int, help="Approve comment ID and trust email for future auto-posting")
    parser.add_argument("--approve-once", type=int, help="Approve comment ID without trusting email")
    parser.add_argument("--reject", type=int, help="Reject/hide comment ID")
    parser.add_argument("--revoke-comment", type=int, help="Reject/hide comment ID and revoke email auto-approval")
    parser.add_argument("--revoke-email", default="", help="Revoke auto-approval for an email address")
    parser.add_argument("--trust-email", default="", help="Approve/restore auto-approval for an email address")

    parser.add_argument("--reply", default="", help="Post slug to post an Author reply on")
    parser.add_argument("--parent", type=int, default=None, help="Parent comment ID for Author reply")
    parser.add_argument("--body", default="", help="Author reply text")
    args = parser.parse_args()

    token = require_token()

    if args.list or args.commenters:
        kind = "commenters" if args.commenters else "comments"
        status_val = args.status
        if kind == "comments" and status_val == "revoked":
            status_val = "rejected"
        code, data = post_json(
            args.base_url,
            "/api/blog/admin/comments/list",
            {"type": kind, "status": status_val, "slug": args.slug, "limit": args.limit},
            token,
        )
        print(f"HTTP {code}: {json.dumps(data, indent=2)}")
        return 0 if (code == 200 and data.get("success")) else 1

    if args.approve is not None:
        payload = {"action": "approve", "comment_id": args.approve}
    elif args.approve_once is not None:
        payload = {"action": "approve_once", "comment_id": args.approve_once}
    elif args.reject is not None:
        payload = {"action": "reject", "comment_id": args.reject}
    elif args.revoke_comment is not None:
        payload = {"action": "revoke", "comment_id": args.revoke_comment}
    elif args.revoke_email:
        payload = {"action": "revoke_email", "email": args.revoke_email}
    elif args.trust_email:
        payload = {"action": "trust_email", "email": args.trust_email}
    elif args.reply:
        if not args.body.strip():
            raise SystemExit("--body is required with --reply.")
        code, data = post_json(
            args.base_url,
            "/api/blog/admin/comments/reply",
            {"slug": args.reply, "parent_id": args.parent, "body": args.body},
            token,
        )
        print(f"HTTP {code}: {json.dumps(data, indent=2)}")
        return 0 if (code == 200 and data.get("success")) else 1
    else:
        parser.print_help()
        return 1

    code, data = post_json(args.base_url, "/api/blog/admin/comments/moderate", payload, token)
    print(f"HTTP {code}: {json.dumps(data, indent=2)}")
    return 0 if (code == 200 and data.get("success")) else 1


if __name__ == "__main__":
    raise SystemExit(main())
