# The page hands its templates the labels already escaped.
s~format_mtubebs_format_labels\(\$formatoptions, \$context\)~format_mtubebs_format_labels(\$formatoptions, \$context, true)~;
