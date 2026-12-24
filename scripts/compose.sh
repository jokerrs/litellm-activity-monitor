#!/usr/bin/env bash
# Use the same image selection as install and update for configuration changes.
set -euo pipefail
source "$(dirname "$0")/common.sh"
compose "$@"
