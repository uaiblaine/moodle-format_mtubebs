# R3a: the export casts a stored description of any shape to a string.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~is_array($contact) && is_scalar($contact['description'] ?? null)~;
    $to = q~is_array($contact)~;
}
s/\Q$from\E/$to/;
