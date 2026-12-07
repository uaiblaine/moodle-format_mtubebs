# A grade item hidden until a date still ahead counts as shown.
s~\(gi\.hidden > 1 AND gi\.hidden <= :now\)~(gi.hidden > 1)~;
