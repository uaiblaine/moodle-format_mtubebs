# get_target() accepts any context, and the posted-id comparison that would otherwise still refuse it is gone too.
s~if \(!\$context instanceof \\context_course\) \{~if (false) {~;
s~if \(\$postedid !== null && \(int\) \$postedid !== \$courseid\) \{~if (false) {~;
