# The match fallback of format_mtubebs_section_label() looks up the stored key.
s~default => \$plural \? get_string\(.section-plural., .format_mtubebs.\) : get_string\(.section., .format_mtubebs.\),~default => get_string(\$key . (\$plural ? '-plural' : ''), 'format_mtubebs'),~;
