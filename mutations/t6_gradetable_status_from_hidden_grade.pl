# The status says passed or failed from a grade the course does not show.
s~\$hasvalue && \$showgrade \? \$grade : null~\$hasvalue ? \$grade : null~;
