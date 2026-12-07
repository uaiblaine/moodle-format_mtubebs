# The site default asks moodle/course:update (a teacher holds it) instead of moodle/site:config.
s~require_capability\(.moodle/site:config., \$target\[.context.\]\);~require_capability('moodle/course:update', \$target['context']);~;
