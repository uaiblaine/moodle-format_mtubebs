# competencies() no longer asks the course competency capabilities.
s~if \(\s*!has_any_capability\(\s*\[[^\]]*\],\s*\$context\s*\)\s*\) \{~if (false) {~s;
