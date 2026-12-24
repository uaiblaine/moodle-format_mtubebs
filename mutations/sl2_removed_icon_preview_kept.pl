# The emptied row keeps the removed link's icon in its preview.
s~(\.val\(''\))\.filter\('\[name="node-icon"\]'\)\.trigger\('change'\);~$1;~;
