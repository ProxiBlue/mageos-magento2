<?php
// Change a variant's price through the repository in the adminhtml area (as an admin save or REST call does).
use Magento\Framework\App\Bootstrap;
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$repo = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
$p = $repo->get($argv[1], true, 0);
$p->setPrice((float)$argv[2]);
$repo->save($p);
echo "saved {$argv[1]} price {$argv[2]}\n";
