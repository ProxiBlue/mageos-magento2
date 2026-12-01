<?php
/**
 * Dump Product::getIdentities() for every simple child of a configurable, freshly loaded, so the
 * output before and after the fix can be diffed. Run from the Magento root:
 *   php repro/dump-identities.php <frontend|adminhtml> <store-id> > identities-<label>.json
 * frontend + store 1 = what a storefront page is tagged with; adminhtml + store 0 = what a save
 * in admin or over REST cleans (the case magento/magento2#36529 fixed).
 */
use Magento\Framework\App\Bootstrap;

require getcwd() . '/app/bootstrap.php';
$area = $argv[1] ?? 'frontend';
$storeId = (int)($argv[2] ?? 1);

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode($area);
$om->get(\Magento\Store\Model\StoreManagerInterface::class)->setCurrentStore($storeId);
$resource = $om->get(\Magento\Framework\App\ResourceConnection::class);
$db = $resource->getConnection();
$childIds = $db->fetchCol(
    $db->select()->distinct()->from($resource->getTableName('catalog_product_super_link'), ['product_id'])
        ->order('product_id')
);
$factory = $om->get(\Magento\Catalog\Model\ProductFactory::class);
$out = [];
foreach ($childIds as $id) {
    $product = $factory->create()->setStoreId($storeId)->load($id);
    $tags = $product->getIdentities();
    sort($tags);
    $out[$id] = $tags;
}
echo json_encode(['area' => $area, 'store' => $storeId, 'children' => count($out), 'identities' => $out], JSON_PRETTY_PRINT), "\n";
