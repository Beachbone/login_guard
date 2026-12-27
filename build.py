#!/usr/bin/env python3
# Login Guard (2FA) - build script
# Copyright (C) 2026 Jürgen Auerbach
# License: GNU GPL2 (or any later version), see LICENSE
"""Build login_guard-<version>.zip with the module files at the archive root (1.6 installer trap)."""
import os, re, zipfile
SRC = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'login_guard')
ver = re.search(r"\$module_version\s*=\s*'([^']+)'", open(os.path.join(SRC, 'info.php')).read()).group(1)
out = os.path.join(os.path.dirname(SRC), f'login_guard-{ver}.zip')
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for root, _, files in os.walk(SRC):
        for f in sorted(files):
            p = os.path.join(root, f)
            z.write(p, os.path.relpath(p, SRC))
print(out)
