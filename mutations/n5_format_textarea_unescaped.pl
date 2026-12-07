# The options textarea holds the raw JSON, not its HTML-escaped spelling.
s~htmlspecialchars\(json_encode\(\$formatoptions\), ENT_QUOTES \| ENT_SUBSTITUTE, .UTF-8.\)~json_encode(\$formatoptions)~;
