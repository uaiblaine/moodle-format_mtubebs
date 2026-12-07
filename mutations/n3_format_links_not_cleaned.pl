# A custom link URL is printed as typed, with no PARAM_URL.
s~\$url = clean_param\(\$url, PARAM_URL\);~\$url = trim(\$url);~;
