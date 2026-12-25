# The contacts finder also reads the options row of another format.
s~cfo\.format = :format AND~(cfo.format = :format OR cfo.format = \\'topics\\') AND~;
