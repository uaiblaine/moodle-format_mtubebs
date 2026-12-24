# The options are read with the labels formatted.
s~(\$options\['formatoptionstext'\] = parent::get_format_options)~\$options = format_mtubebs_format_labels(\$options, \$this->get_context(), true);\n        $1~;
