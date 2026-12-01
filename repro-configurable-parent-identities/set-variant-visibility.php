<?php
/**
 * Repro setup: make the Luma sample-data men's hoodie variants (simple children of configurables,
 * already assigned to "Hoodies & Sweatshirts") visible in the catalog, exactly as the admin mass
 * action "Update attributes > Visibility" does. Usage (inside the web container, Magento root):
 *   php repro/set-variant-visibility.php [visibility=2] [sku-prefix=MH]
 * Visibility: 1 = Not Visible Individually (sample-data default), 2 = Catalog, 4 = Catalog, Search.
 */
use Magento\Framework\App\Bootstrap;

require getcwd() . '/app/bootstrap.php';
$visibility = (int)($argv[1] ?? 2);
$prefix = $argv[2] ?? 'MH';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');

$collection = $om->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class)
    ->addAttributeToFilter('sku', ['like' => $prefix . '%'])
    ->addAttributeToFilter('type_id', 'simple');
$ids = $collection->getAllIds();
$om->get(\Magento\Catalog\Model\Product\Action::class)->updateAttributes($ids, ['visibility' => $visibility], 0);
printf("visibility=%d set on %d simple products with SKU %s*\n", $visibility, count($ids), $prefix);
