# The modal parameter of the address is returned without the allowlist again.
s~if \(!/\^\[a-z0-9_-\]\{1,32\}\$/i\.test\(modal\)\) \{~if (!modal) {~;
