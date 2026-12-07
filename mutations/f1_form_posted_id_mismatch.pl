# get_target() no longer refuses a posted id that is not the context's course.
s~if \(\$postedid !== null && \(int\) \$postedid !== \$courseid\) \{~if (false) {~;
