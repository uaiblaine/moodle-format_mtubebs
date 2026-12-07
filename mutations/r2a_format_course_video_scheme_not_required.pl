# format.php hands a stored course video without an http or https scheme to the type lookup.
s#\Qif (preg_match('~^https?://~i', \E\$coursevideo\Q) !== 1) {\E#if (false) {#;
