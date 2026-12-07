# A contact's description is kept as posted, markup and length included.
s~'description' => core_text::substr\(clean_param\(\$description, PARAM_TEXT\), 0, 255\),~'description' => \$description,~;
