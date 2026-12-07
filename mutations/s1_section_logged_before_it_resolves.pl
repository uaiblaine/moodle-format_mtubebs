# course_section_view() runs before the section id is resolved against the course's sections.
s~\n\s*course_section_view\(\$context, \(int\) \$section->id, !\$section->uservisible\);~~;
s~(\n\s*)(\$section = \$sectioninfos\[\$sectionid\] \?\? null;)~${1}course_section_view(\$context, (int) \$sectionid, false);${1}${2}~;
