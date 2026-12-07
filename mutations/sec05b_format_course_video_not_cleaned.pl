# format.php hands the stored course video to the type lookup as it is.
s~\$coursevideo = clean_param\(trim\(\(string\) \$formatoptions\['coursevideo'\]\), PARAM_URL\);~\$coursevideo = trim((string) \$formatoptions['coursevideo']);~;
