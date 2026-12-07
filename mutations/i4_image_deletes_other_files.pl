# Every overview file counts as an old image and is deleted.
s~if \(file_mimetype_in_typegroup\(\$file->get_mimetype\(\), 'web_image'\)\) \{~if (true) {~;
