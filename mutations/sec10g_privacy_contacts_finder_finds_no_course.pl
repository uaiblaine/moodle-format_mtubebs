# get_contexts_for_userid() ignores the courses whose contacts list names the user.
s~if \(isset\(self::contact_userids\(\$contacts\)\[\$userid\]\)\) \{~if (false) {~;
