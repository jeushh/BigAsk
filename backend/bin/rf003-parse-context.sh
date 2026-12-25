#!/usr/bin/env bash
# Source from the guarded verifier. Input is the loader's stdout after command
# substitution removed its final newline. Never print or export the raw input.
rf003_parse_context() {
    local LC_ALL=C
    local kid='' key=''
    signing_key_id=''
    signing_key=''
    { IFS= read -r kid && IFS= read -r key; } <<<"$credential_output" || return 1
    [[ "$credential_output" == "$kid"$'\n'"$key" ]] || return 1
    [[ -n "$kid" && ${#kid} -le 32 && "$kid" != *[!a-zA-Z0-9_-]* ]] || return 1
    [[ ${#key} -eq 64 && "$key" != *[!a-f0-9]* ]] || return 1
    signing_key_id="$kid"
    signing_key="$key"
}
