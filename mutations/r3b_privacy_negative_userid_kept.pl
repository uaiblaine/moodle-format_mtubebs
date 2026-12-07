# entry_userid() returns a stored negative number as a user id.
s~\Qreturn \E\$userid\Q > 0 ? \E\$userid\Q : 0;\E~return \$userid;~;
