# The privacy code reads the stored list through the form's normaliser, with its cap and cleaning.
s~return \$decoded;~return format_mtubebs_normalize_coursecontacts(\$decoded);~;
s~return is_array\(\$stored\) \? \$stored : \[\];~return is_array(\$stored) ? format_mtubebs_normalize_coursecontacts(\$stored) : [];~;
