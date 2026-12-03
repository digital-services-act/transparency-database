#!/bin/bash -l
set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd)"
PIPELINE_DIR="$PROJECT_ROOT/pipeline"
VENV_DIR="$PIPELINE_DIR/.venv"

python3 -m venv "$VENV_DIR"
"$VENV_DIR/bin/python" -m pip install \
    --disable-pip-version-check \
    --no-cache-dir \
    -r "$PIPELINE_DIR/requirements.txt"

echo "Parquet pipeline Python environment is ready."
