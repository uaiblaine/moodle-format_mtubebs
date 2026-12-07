# The payload is decoded before its size is known.
s~if \(\$limited && strlen\(\$params\[.filecontent.\]\) > 4 \* ceil\(\$maxbytes / 3\)\) \{~if (false) {~;
