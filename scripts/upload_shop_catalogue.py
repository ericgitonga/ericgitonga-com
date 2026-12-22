#!/usr/bin/env python3
"""Upload dudu-merchandise shop catalogue images to AngryHosting via strict FTPS.

Uploads `{thumbs,thumbs-sm,full,bookmarks}` from
`/home/gitonga/Develop/projects/dudu-merchandise/static/images/catalogue`
to `/ericgitonga.com/media/shop-catalogue/` without committing 106 MB into Git.

Features:
- Strict TLS 1.2+ FTPS via `.github/scripts/ftps_deploy.py::connect_verified_ftps`
- Resumable: skips remote files whose byte size already matches local size
- Never deletes remote files
- Supports `--dry-run` to preview uploads without connecting

Usage:
    python3 scripts/upload_shop_catalogue.py --dry-run
    python3 scripts/upload_shop_catalogue.py
"""
from __future__ import annotations

import argparse
import os
import posixpath
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(REPO_ROOT / ".github" / "scripts"))

DEFAULT_SOURCE = Path("/home/gitonga/Develop/projects/dudu-merchandise/static/images/catalogue")
DEFAULT_REMOTE_ROOT = "/ericgitonga.com/media/shop-catalogue"
SUBDIRS = ("thumbs", "thumbs-sm", "full", "bookmarks")
CONFIG_PATH = Path.home() / ".config" / "ericgitonga_ftp.env"
ENV_LOCAL_PATH = REPO_ROOT / ".env.local"


def load_env_file(path: Path) -> dict[str, str]:
    data: dict[str, str] = {}
    if not path.is_file():
        return data
    for raw in path.read_text(encoding="utf-8", errors="ignore").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        data[k.strip()] = v.strip().strip('"').strip("'")
    return data


def load_ftp_creds() -> tuple[str, str, str]:
    file_env: dict[str, str] = {}
    file_env.update(load_env_file(ENV_LOCAL_PATH))
    file_env.update(load_env_file(CONFIG_PATH))

    def get(*keys: str) -> str:
        for k in keys:
            val = os.environ.get(k) or file_env.get(k) or ""
            if val.strip():
                return val.strip()
        return ""

    host = get("ANGRYHOSTING_FTP_HOST", "FTP_SERVER")
    user = get("ANGRYHOSTING_FTP_USER", "FTP_USERNAME")
    passwd = get("ANGRYHOSTING_FTP_PASS", "FTP_PASSWORD")
    return host, user, passwd


def ensure_remote_dir(ftp, remote_dir: str, created: set[str]) -> None:
    if remote_dir in created:
        return
    parts = [p for p in remote_dir.split("/") if p]
    cur = ""
    for part in parts:
        cur = f"{cur}/{part}"
        if cur in created:
            continue
        try:
            ftp.cwd(cur)
        except Exception:
            ftp.mkd(cur)
            ftp.cwd(cur)
        created.add(cur)


def collect_files(source_root: Path) -> list[tuple[Path, str]]:
    files: list[tuple[Path, str]] = []
    for sub in SUBDIRS:
        sub_dir = source_root / sub
        if not sub_dir.is_dir():
            continue
        for p in sorted(sub_dir.rglob("*")):
            if p.is_file():
                rel = p.relative_to(source_root).as_posix()
                files.append((p, rel))
    return files


def main() -> None:
    parser = argparse.ArgumentParser(description="Upload shop catalogue images to AngryHosting FTPS.")
    parser.add_argument("--source", type=Path, default=DEFAULT_SOURCE, help="Local catalogue directory")
    parser.add_argument("--remote-root", default=DEFAULT_REMOTE_ROOT, help="Remote FTPS directory")
    parser.add_argument("--dry-run", action="store_true", help="List files and sizes without connecting")
    parser.add_argument("--force", action="store_true", help="Re-upload even if remote size matches")
    args = parser.parse_args()

    if not args.source.is_dir():
        raise SystemExit(f"Source directory not found: {args.source}")

    files = collect_files(args.source)
    total_bytes = sum(p.stat().st_size for p, _ in files)
    print(f"Found {len(files)} catalogue file(s) ({total_bytes / (1024 * 1024):.2f} MB) in {args.source}")

    if args.dry_run:
        for sub in SUBDIRS:
            sub_files = [p for p, rel in files if rel.startswith(sub + "/")]
            sub_mb = sum(p.stat().st_size for p in sub_files) / (1024 * 1024)
            print(f"  {sub:10s}: {len(sub_files):4d} files ({sub_mb:5.2f} MB)")
        print(f"Target remote root: {args.remote_root}")
        print("Dry run complete — no FTP connection opened.")
        return

    host, user, passwd = load_ftp_creds()
    if not host or not user or not passwd:
        raise SystemExit(
            "Missing FTPS credentials. Set ANGRYHOSTING_FTP_HOST / _USER / _PASS (or FTP_SERVER / _USERNAME / _PASSWORD) "
            f"in environment or {CONFIG_PATH}."
        )

    from ftps_deploy import connect_verified_ftps

    tls_servername = "angryhosting.com" if not host.endswith("angryhosting.com") else host
    ftp = connect_verified_ftps(host, user, passwd, tls_servername=tls_servername)
    print(f"Connected via verified FTPS to {host} (TLS SNI: {tls_servername})")

    created_dirs: set[str] = set()
    uploaded = 0
    skipped = 0
    try:
        for idx, (local_path, rel) in enumerate(files, 1):
            remote_path = posixpath.join(args.remote_root.rstrip("/"), rel)
            remote_dir = posixpath.dirname(remote_path)
            ensure_remote_dir(ftp, remote_dir, created_dirs)

            local_size = local_path.stat().st_size
            if not args.force:
                try:
                    remote_size = ftp.size(remote_path)
                    if remote_size == local_size:
                        skipped += 1
                        continue
                except Exception:
                    pass

            with local_path.open("rb") as fh:
                ftp.storbinary(f"STOR {remote_path}", fh)
            uploaded += 1
            if uploaded % 100 == 0 or idx == len(files):
                print(f"  [{idx}/{len(files)}] uploaded={uploaded} skipped={skipped}")
    finally:
        try:
            ftp.quit()
        except Exception:
            pass

    print(f"\nDone! Uploaded: {uploaded} | Skipped (already present): {skipped}")
    print("Set SHOP_MEDIA_BASE_URL=https://media.ericgitonga.com/shop-catalogue in production .env to switch off shop.ericgitonga.com fallback.")


if __name__ == "__main__":
    main()
