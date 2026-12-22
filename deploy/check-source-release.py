#!/usr/bin/env python3
"""Check a source-release ZIP by file name and metadata without extracting it."""
import argparse
import stat
import sys
import zipfile
from pathlib import PurePosixPath

DENY_TREES = {'__MACOSX', '.git', 'vendor', 'node_modules'}
DENY_NAMES = {'.DS_Store', '.phpunit.result.cache', 'auth.json', '__shipping_layout_probe.html',
              '_ordering_compact_qa.html', 'bq-preview.html'}
DENY_SUFFIXES = ('.log', '.sql', '.sqlite', '.sqlite-wal', '.sqlite-shm', '.pem', '.key', '.p12', '.zip')
REQUIRED = {'artisan', 'composer.lock', 'package-lock.json', 'public/index.php'}


def allowed(path, info):
    if path.is_absolute() or not path.parts or '..' in path.parts or '\\' in info.filename:
        return False
    if stat.S_ISLNK(info.external_attr >> 16):
        return False
    if any(part in DENY_TREES or part in DENY_NAMES or part.startswith('._') for part in path.parts):
        return False
    if any(part.startswith('.env') and part != '.env.example' for part in path.parts):
        return False
    if not info.is_dir() and path.name.lower().endswith(DENY_SUFFIXES):
        return False
    if path.parts[0] == 'storage' and not info.is_dir() and path.name != '.gitignore':
        return False
    if path.parts[:2] == ('bootstrap', 'cache') and not info.is_dir() and path.name != '.gitignore':
        return False
    return path.parts[:2] not in {('public', 'storage'), ('public', 'hot')}


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('archive')
    args = cli.parse_args()
    with zipfile.ZipFile(args.archive) as archive:
        entries = archive.infolist()
        bad = [entry.filename for entry in entries if not allowed(PurePosixPath(entry.filename), entry)]
        names = [PurePosixPath(entry.filename).as_posix() for entry in entries if not entry.is_dir()]
        missing = REQUIRED - set(names)
        if bad or missing or len(names) != len(set(names)):
            for name in bad:
                print(f'Not allowed: {name!r}', file=sys.stderr)
            if missing:
                print('Missing project files: '+', '.join(sorted(missing)), file=sys.stderr)
            if len(names) != len(set(names)):
                print('Duplicate ZIP entry paths.', file=sys.stderr)
            return 1
        if archive.testzip() is not None:
            print('ZIP integrity check failed.', file=sys.stderr)
            return 1
    print(f'Source ZIP passed integrity and release-file checks ({len(names)} files).')
    return 0


if __name__ == '__main__':
    sys.exit(main())
