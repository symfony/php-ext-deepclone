--TEST--
deepclone_to_array() leaves no placeholder or empty entry in masks
--EXTENSIONS--
deepclone
--FILE--
<?php

class MaskHolder
{
    public $a;
}

class MaskState
{
    public $data;

    public function __serialize(): array
    {
        return $this->data;
    }

    public function __unserialize(array $data): void
    {
        $this->data = $data;
    }
}

// A shared reference to a scalar needs no ref mask
$v = [1];
$v[] = &$v[0];
var_dump(isset(deepclone_to_array($v)['refMasks']));

// Unwrapping a reference seen once leaves no placeholder behind, in property
// masks, state masks and the masks of shared reference values
$x = 1;
$o = new MaskHolder();
$o->a = [&$x, new stdClass()];
echo json_encode(deepclone_to_array($o)['resolve']), "\n";

$y = 1;
$s = new MaskState();
$s->data = ['k' => [&$y, new stdClass()]];
echo json_encode(deepclone_to_array($s)['states']), "\n";

$z = 1;
$w = ['k' => [&$z, new stdClass()]];
echo json_encode(deepclone_to_array([&$w, &$w])['refMasks']), "\n";

// A dense packed mask still drops plain slots and nested masks that become empty.
$obj = new stdClass();
$dense = array_fill(0, 64, $obj);
$plain = 12;
$plainOnce = 13;
$dense[4] = [$obj, &$plain];
$dense[5] = [&$plainOnce];
$dense[6] = 'scalar';
$payload = deepclone_to_array($dense);
var_dump(count($payload['mask']), $payload['mask'][4], isset($payload['mask'][5]), isset($payload['mask'][6]));
$restored = deepclone_from_array($payload);
var_dump($restored[4][0] === $restored[63], $restored[4][1], $restored[5][0], $restored[6]);
?>
--EXPECT--
bool(false)
{"stdClass":{"a":[{"1":true}]}}
{"2":[0,{"k":[1,1]},{"k":{"1":true}}]}
{"1":{"k":{"1":true}}}
int(62)
array(1) {
  [0]=>
  bool(true)
}
bool(false)
bool(false)
bool(true)
int(12)
int(13)
string(6) "scalar"
