# get_config_for_external() returns every option, the raw options text included.
s~return array_intersect_key\(\$options, array_flip\(format_mtubebs_viewer_option_keys\(\)\)\);~return \$options;~;
