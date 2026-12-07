# The contacts save keeps every posted user id, not only the people the editor offers.
s~fn\(array \$contact\): bool => in_array\(\$contact\['userid'\], \$offered, true\)~fn(array \$contact): bool => true~;
