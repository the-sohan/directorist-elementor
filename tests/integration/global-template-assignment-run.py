#!/usr/bin/env python3
"""Run the five exact Elementor global Theme Builder families on isolated wp82."""
import json
import shutil
import subprocess
from pathlib import Path

PAIRED = Path(__file__).resolve().parents[2]
AI = PAIRED.parent / 'directorist-ai-phase5-integration'
PLUGIN = AI / '.qa/integration/wp71/wp-content/plugins/directorist-elementor/inc/ai'
FAMILIES = ('taxonomy_category', 'taxonomy_location', 'taxonomy_tag', 'author_listing', 'home_search')
FILES = ('ElementorTemplateAssignmentAdapter.php', 'ElementorDraftConditionGuard.php')
BASE = ['docker', 'compose', '-p', 'dai-p5-final', '-f', 'tests/integration/compose.yml', '--env-file', '.qa/integration/docker.env', 'run', '--rm', '--volume', f'{PAIRED}:/paired-source:ro', 'wp82', 'eval-file', '/paired-source/tests/global-template-assignment-native.php']

originals = {name: (PLUGIN / name).read_bytes() for name in FILES}
try:
    for name in FILES:
        shutil.copyfile(PAIRED / 'inc/ai' / name, PLUGIN / name)
    for family in FAMILIES:
        result = subprocess.run(BASE + [family], cwd=AI, capture_output=True, text=True, timeout=90)
        if result.returncode:
            raise RuntimeError(f'{family}: {result.stderr[-1400:]}')
        data = json.loads(result.stdout.splitlines()[-1])
        if data.get('status') != 'passed' or data.get('family') != family:
            raise RuntimeError(f'{family}: native fixture returned an unexpected result')
        print(json.dumps(data))
finally:
    for name, content in originals.items():
        (PLUGIN / name).write_bytes(content)
    print('Elementor paired QA adapter/guard files restored.')
