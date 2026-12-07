# The earlier draft: the area is emptied before the new image is scanned and stored.
s~(\n\s*// Scanned as core scans a file picker upload)~\n        \$fs->delete_area_files(\$context->id, 'course', 'overviewfiles', 0);$1~;
