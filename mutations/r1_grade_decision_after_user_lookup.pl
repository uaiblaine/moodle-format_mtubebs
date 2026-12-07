# The other-users decision is taken after the user lookup, so a missing id answers differently.
s~\n\s*if \(\$userid !== 0 && !self::may_view_others_grades\(\$course, \$context, \$userid\)\) \{\n\s*throw new moodle_exception\(.nopermissiontoviewgrades., .error.\);\n\s*\}~~;
s~(core_user::require_active_user\(core_user::get_user\(\$userid, .\*., MUST_EXIST\)\);\n        \})~${1}\n        if (\$userid !== (int) \$USER->id && !self::may_view_others_grades(\$course, \$context, \$userid)) {\n            throw new moodle_exception('nopermissiontoviewgrades', 'error');\n        }~;
