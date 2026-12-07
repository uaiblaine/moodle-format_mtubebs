# The earlier draft: the first character of the gradebook roles setting is taken for the role id.
s~\$studentrole = \(int\) explode\(',', \(string\) get_config\('core', 'gradebookroles'\)\)\[0\];~\$studentrole = (string) get_config('core', 'gradebookroles');~;
s~: \$studentrole,~: \$studentrole[0],~;
