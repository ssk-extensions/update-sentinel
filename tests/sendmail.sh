#!/bin/sh
# Update Sentinel - local sendmail replacement for the test site (Linux/macOS).
# The mail is written as .eml into tests/mails and is NOT sent.
exec php "$(dirname "$0")/mail-capture.php" "$@"
