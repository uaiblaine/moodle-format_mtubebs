# remove_course_contacts() keeps every contact, so a deleted user stays listed.
s~\$kept = \$userids === null \? \[\] : array_values~\$kept = \$userids === null ? [] : \$contacts; \$unused = array_values~;
