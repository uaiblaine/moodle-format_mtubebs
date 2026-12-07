# The announcement link is printed as stored, with no PARAM_URL.
s~clean_param\(trim\(\(string\) \$formatoptions\[.announcementlink.\]\), PARAM_URL\)~trim((string) \$formatoptions['announcementlink'])~;
