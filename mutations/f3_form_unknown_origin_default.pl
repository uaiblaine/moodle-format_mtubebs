# An unknown origin falls through to the course settings page instead of being refused.
s~default => throw new \\invalid_parameter_exception\(.origin.\),~default => 'courseedit',~;
