# The new image keeps the free name it was stored under.
s~\n\s*if \(\$file->get_filename\(\) !== \$filename\) \{\n\s*\$file->rename\(./., \$filename\);\n\s*\}~~;
