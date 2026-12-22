#!/usr/bin/env python3
"""Check the shipped source guard; this does not validate a live Nginx server."""

from pathlib import Path
import re
import sys


CONFIG = Path(__file__).with_name("nextplay-static-cache.conf.example")
IMAGE_ALLOWLIST = r"(.+\.(?:avif|webp|png|jpe?g|gif))$"


def main() -> int:
    source = "\n".join(line.split("#", 1)[0] for line in CONFIG.read_text().splitlines())
    checked = [
        (r"(?m)^location\s+=\s+/storage\s+\{\s*return 404;\s*\}", "deny bare storage path"),
        (
            r"(?m)^location\s+\^~\s+/storage/\s+\{\s*location\s+~\*\s+"
            + re.escape("^/storage/" + IMAGE_ALLOWLIST)
            + r"\s+\{\s*alias /var/www/nextplay/storage/app/public/\$1;[^{}]*\}\s*return 404;\s*\}",
            "protect legacy /storage/ and allow only public raster images",
        ),
        (
            r"(?m)^location\s+~\*\s+"
            + re.escape("^/media/" + IMAGE_ALLOWLIST)
            + r"\s+\{\s*alias /var/www/nextplay/storage/app/public/\$1;",
            "retain the public raster media alias",
        ),
        (
            r"(?m)^location\s+\^~\s+/build/\s+\{\s*root /var/www/nextplay/public;",
            "retain the public build asset root",
        ),
    ]
    failures = [description for pattern, description in checked if not re.search(pattern, source)]
    if failures:
        for failure in failures:
            print("FAIL: " + failure, file=sys.stderr)
        return 1
    print(f"Passed {len(checked)} shipped Nginx source checks; live config was not checked.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
