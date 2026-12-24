# The only row's branch leaves before the posted links are rewritten.
s~(\.val\(''\))\.filter\('\[name="node-icon"\]'\)\.trigger\('change'\);~$1; return;~;
