# get_contexts_for_userid() reads no stored preference.
s~foreach \(self::get_stored_course_preferences\(\$userid\) as \$entry\) \{~foreach ([] as \$entry) {~;
