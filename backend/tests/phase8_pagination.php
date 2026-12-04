<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Utils\Pagination;
$cases=[
 [[],[50,0]],
 [['limit'=>'25','page'=>'3'],[25,50]],
 [['limit'=>'99999999999999999999999','page'=>'3'],[100,200]],
 [['limit'=>'-1','page'=>'-2'],[50,0]],
 [['limit'=>['25'],'offset'=>['100']],[50,0]],
 [['limit'=>'10','offset'=>'-10','page'=>'3'],[10,0]],
 [['limit'=>'25','offset'=>'17','page'=>'3'],[25,17]],
 [['limit'=>'0','page'=>'3'],[50,100]],
 [['limit'=>'25','page'=>(string)PHP_INT_MAX],[25,intdiv(PHP_INT_MAX,25)*25]],
 [['limit'=>'1','page'=>(string)PHP_INT_MIN],[1,0]]
];
foreach ($cases as [$params,$expected]) {
 if (Pagination::bounds($params)!==$expected) throw new RuntimeException('Pagination case failed: '.json_encode($params));
}
if (Pagination::bounds(['limit'=>'1000'],50,1000)!==[1000,0]) throw new RuntimeException('Existing employee selector compatibility failed');
echo "Phase 08 pagination boundary tests passed\n";
