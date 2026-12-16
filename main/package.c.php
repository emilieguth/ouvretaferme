<?php
Package::setList([
	'account' => 'accounting',
	'aggregate' => 'internal',
	'amap' => 'commercialisation',
	'api' => 'framework',
	'asset' => 'accounting',
	'bank' => 'accounting',
	'block' => 'base',
	'cash' => 'accounting',
	'catalog' => 'commercialisation',
	'communication' => 'internal',
	'company' => 'accounting',
	'core' => 'framework',
	'dashboard' => 'base',
	'data' => 'internal',
	'design' => 'main',
	'dev' => 'framework',
	'editor' => 'framework',
	'entry' => 'base',
	'example' => 'framework',
	'external' => 'commercialisation',
	'fees' => 'accounting',
	'financialYear' => 'accounting',
	'gallery' => 'production',
	'help' => 'accounting',
	'hr' => 'base',
	'invoicing' => 'accounting',
	'journal' => 'accounting',
	'language' => 'framework',
	'law' => 'accounting',
	'learning' => 'main',
	'loan' => 'accounting',
	'mail' => 'base',
	'main' => 'main',
	'map' => 'production',
	'media' => 'base',
	'migration' => 'internal',
	'network' => 'base',
	'note' => 'base',
	'notification' => 'base',
	'overview' => 'accounting',
	'pass' => 'commercialisation',
	'payment' => 'commercialisation',
	'planning' => 'production',
	'plant' => 'production',
	'portability' => 'base',
	'preaccounting' => 'accounting',
	'product' => 'base',
	'projection' => 'accounting',
	'proof' => 'accounting',
	'queue' => 'framework',
	'quotation' => 'commercialisation',
	'reference' => 'base',
	'scene' => 'base',
	'securing' => 'internal',
	'security' => 'internal',
	'selling' => 'commercialisation',
	'sequence' => 'production',
	'series' => 'production',
	'session' => 'framework',
	'shop' => 'commercialisation',
	'storage' => 'framework',
	'structure' => 'base',
	'taxReturn' => 'accounting',
	'thirdParty' => 'accounting',
	'toolbox' => 'production',
	'town' => 'accounting',
	'user' => 'base',
	'util' => 'framework',
	'vat' => 'accounting',
	'website' => 'main',
	'work' => 'production',
]);

Package::setObservers([
	'lib' => [
		'data' => [
			'getAnonymizeRules' => ['account', 'amap', 'asset', 'bank', 'cash', 'catalog', 'company', 'external', 'fees', 'financialYear', 'invoicing', 'journal', 'loan', 'mail', 'pass', 'payment', 'projection', 'proof', 'quotation', 'selling', 'shop', 'taxReturn', 'thirdParty', 'vat'],
			'getAnonymizeReference' => ['company'],
			'getAnonymizeTruncate' => ['company', 'external', 'help', 'mail', 'selling', 'taxReturn'],
			'getScriptRoute' => ['data'],
			'getScriptElsewhere' => ['data'],
			'getScriptIrreversible' => ['data'],
			'checkScript' => ['data'],
		],
		'dev' => [
			'integrity' => ['account', 'api', 'bank', 'invoicing', 'queue', 'selling', 'structure', 'vat'],
			'getMissingAccounts' => ['account'],
			'cashflowInconsistency' => ['bank'],
			'getVatAlreadyCollected' => ['invoicing'],
			'getFactored' => ['invoicing'],
			'getSubcontracting' => ['invoicing'],
			'getSelfBilled' => ['invoicing'],
			'getPartlyPaidByThirdParty' => ['invoicing'],
			'getAbandonnedWarnings' => ['invoicing'],
			'getPartiallyApproved' => ['invoicing'],
			'getMultiSellers' => ['invoicing'],
			'getStuck' => ['queue'],
			'getVatByRate' => ['selling'],
			'getSilentVat' => ['selling'],
			'getGhostInvoice' => ['selling'],
			'getVersion' => ['structure'],
			'checkVatRules' => ['vat'],
		],
		'portability' => [
			'getExportProperties' => ['account', 'asset', 'bank', 'cash', 'catalog', 'external', 'fees', 'financialYear', 'journal', 'loan', 'pass', 'payment', 'proof', 'selling', 'shop', 'taxReturn', 'thirdParty', 'vat'],
			'getExportModulesOut' => ['amap', 'cash', 'company', 'financialYear', 'help', 'invoicing', 'mail', 'payment', 'quotation', 'selling', 'shop', 'taxReturn', 'vat'],
			'getExportModulesFollow' => ['cash', 'payment'],
			'getExportModulesCommon' => ['catalog', 'company', 'pass', 'payment', 'selling', 'shop'],
			'getExportModulesReference' => ['company', 'selling', 'shop'],
			'getExportModulesChild' => ['shop'],
		],
		'structure' => [
			'getFeatures' => ['account', 'amap', 'financialYear', 'projection'],
			'createStructure' => ['amap', 'payment', 'quotation', 'selling'],
			'closeStructure' => ['amap', 'payment', 'shop', 'website'],
			'getDemoPropertiesExclude' => ['bank', 'cash', 'financialYear', 'journal', 'payment', 'proof', 'selling', 'vat'],
			'getSchoolModulesExclude' => ['catalog'],
			'getDemoModulesExclude' => ['company', 'payment', 'selling', 'shop'],
			'getDemoModulesWhole' => ['company', 'selling'],
			'getDemoPropertiesShow' => ['payment', 'selling'],
			'getDuplicateCounts' => ['selling'],
		],
		'mail' => [
			'getCustomizeTypes' => ['amap', 'mail', 'quotation', 'shop'],
		],
		'main' => [
			'getDataLists' => ['amap', 'asset', 'preaccounting', 'product', 'selling', 'series', 'thirdParty'],
			'getSendLib' => ['mail'],
			'hasNewsletterForm' => ['mail'],
		],
		'media' => [
			'getTypes' => ['amap', 'selling', 'shop'],
		],
		'payment' => [
			'walletCreated' => ['amap', 'bank', 'pass'],
			'getWalletReserved' => ['amap'],
			'paymentDeletedRecalculated' => ['bank'],
			'paymentDeleted' => ['invoicing'],
			'paymentReplaced' => ['invoicing'],
			'paymentsRemoved' => ['invoicing'],
			'paymentsReplaced' => ['preaccounting'],
		],
		'product' => [
			'isUsed' => ['amap', 'catalog', 'selling'],
			'createVariant' => ['catalog', 'selling'],
			'synchronizeDependencies' => ['catalog', 'quotation'],
			'unifyPrices' => ['catalog', 'selling'],
			'detachProduct' => ['quotation', 'selling', 'toolbox'],
		],
		'website' => [
			'getWidgets' => ['amap', 'shop'],
			'buildNewsletter' => ['mail'],
			'registerNewsletter' => ['mail'],
			'sendingToVisitor' => ['mail'],
		],
		'queue' => [
			'getConsumers' => ['api', 'bank', 'company', 'external', 'financialYear', 'invoicing', 'loan', 'notification', 'portability', 'preaccounting', 'proof'],
		],
		'selling' => [
			'invoiceCreated' => ['bank'],
			'invoiceCanceled' => ['bank'],
			'saleCanceled' => ['bank'],
			'creditNoteCreated' => ['cash'],
			'saleCustomerUpdated' => ['cash'],
			'customerMerged' => ['financialYear'],
			'invoiceDeleted' => ['preaccounting'],
		],
		'user' => [
			'logIn' => ['learning', 'network', 'quotation', 'session'],
			'dropClose' => ['learning', 'network'],
			'canUpdate' => ['main'],
			'sendVerifyEmail' => ['main'],
			'signUpCreate' => ['main', 'quotation', 'selling'],
			'close' => ['main'],
			'update' => ['selling'],
			'logInExternal' => ['session'],
			'logOut' => ['session'],
		],
		'learning' => [
			'getMailTemplate' => ['mail'],
			'getPlaceholders' => ['main'],
		],
		'lime' => [
			'loadConf' => ['media'],
		],
		'shop' => [
			'salePaid' => ['pass', 'shop'],
			'saleFailed' => ['pass', 'shop'],
			'deleted' => ['pass'],
			'getPublicOffers' => ['pass'],
			'saleConfirmed' => ['shop'],
			'saleUpdated' => ['shop'],
			'saleCanceled' => ['shop'],
			'sharedCardUnwound' => ['shop'],
			'sharedCardPaidLate' => ['shop'],
		],
		'bank' => [
			'cashflowImported' => ['proof'],
		],
		'api' => [
			'keyCreate' => ['securing'],
			'keyRevoke' => ['securing'],
			'applicationAuthorize' => ['securing'],
			'applicationRevoke' => ['securing'],
			'officialRevoke' => ['securing'],
			'getWebhookTypes' => ['series', 'shop'],
		],
		'entry' => [
			'getIntentions' => ['selling'],
		],
		'external' => [
			'customerConfirmed' => ['thirdParty'],
		],
		'planning' => [
			'getDue' => ['toolbox'],
			'getDueStructures' => ['toolbox'],
			'describeDue' => ['toolbox'],
		],
	],
	'ui' => [
		'dev' => [
			'apiLabels' => ['account', 'api', 'asset', 'bank', 'cash', 'catalog', 'financialYear', 'hr', 'invoicing', 'journal', 'learning', 'map', 'note', 'payment', 'planning', 'plant', 'product', 'proof', 'selling', 'sequence', 'series', 'shop', 'structure', 'thirdParty', 'toolbox', 'user', 'vat', 'work'],
			'apiFields' => ['account', 'api', 'asset', 'bank', 'cash', 'financialYear', 'invoicing', 'journal', 'learning', 'map', 'note', 'planning', 'plant', 'product', 'proof', 'selling', 'sequence', 'series', 'shop', 'structure', 'toolbox', 'user', 'vat', 'work'],
			'apiRoutes' => ['api', 'financialYear', 'learning', 'note', 'planning', 'plant', 'product', 'proof', 'selling', 'series', 'shop', 'structure', 'work'],
			'apiScopes' => ['learning', 'proof'],
		],
		'structure' => [
			'getFeatureLabels' => ['account', 'amap', 'financialYear', 'projection'],
			'getVatForms' => ['product'],
		],
		'main' => [
			'getAdminLinks' => ['amap', 'payment'],
			'getDataLists' => ['amap', 'asset', 'preaccounting', 'product', 'selling', 'series', 'thirdParty'],
			'getNewsletter' => ['mail'],
		],
		'learning' => [
			'getCustomizeUrl' => ['mail'],
			'getMailExample' => ['mail'],
			'getPlaceholderLabels' => ['main'],
			'getPlaceholderRenderers' => ['main'],
		],
		'util' => [
			'isAsteriskInfoVisible' => ['main'],
		],
		'shop' => [
			'getPublicOffersUi' => ['pass'],
		],
		'entry' => [
			'getIntentions' => ['selling'],
		],
		'api' => [
			'getWebhookTypeLabels' => ['series', 'shop'],
			'getWebhookTypeConditions' => ['series', 'shop'],
		],
		'planning' => [
			'getDue' => ['toolbox'],
			'getDueTitle' => ['toolbox'],
		],
	],
]);

ApiRoute::autoload(
	function() {
		\ApiRoute::expose('account\Account');
		\ApiRoute::expose('api\WebhookDelivery');
		\ApiRoute::expose('api\Webhook');
		\ApiRoute::expose('asset\Allocation');
		\ApiRoute::expose('asset\Amortization');
		\ApiRoute::expose('asset\Asset');
		\ApiRoute::expose('asset\Depreciation');
		\ApiRoute::expose('asset\Revision');
		\ApiRoute::expose('bank\BankAccount');
		\ApiRoute::expose('bank\Cashflow');
		\ApiRoute::expose('bank\Reconciliation');
		\ApiRoute::expose('cash\Cash');
		\ApiRoute::expose('cash\Register');
		\ApiRoute::expose('catalog\Catalog');
		\ApiRoute::expose('catalog\Offer');
		\ApiRoute::expose('financialYear\FinancialYear');
		\ApiRoute::expose('hr\Absence');
		\ApiRoute::expose('hr\Contract');
		\ApiRoute::expose('hr\Presence');
		\ApiRoute::expose('hr\Teammate');
		\ApiRoute::expose('hr\WorkingTime');
		\ApiRoute::expose('invoicing\Event');
		\ApiRoute::expose('invoicing\Invoicing');
		\ApiRoute::expose('invoicing\Line');
		\ApiRoute::expose('journal\JournalCode');
		\ApiRoute::expose('journal\Operation');
		\ApiRoute::expose('journal\Pattern');
		\ApiRoute::expose('learning\Block');
		\ApiRoute::expose('learning\Chapter');
		\ApiRoute::expose('learning\Course');
		\ApiRoute::expose('learning\DateEnrollment');
		\ApiRoute::expose('learning\Date');
		\ApiRoute::expose('learning\Faq');
		\ApiRoute::expose('learning\Lesson');
		\ApiRoute::expose('learning\Phase');
		\ApiRoute::expose('learning\Question');
		\ApiRoute::expose('map\Bed');
		\ApiRoute::expose('map\Plot');
		\ApiRoute::expose('map\Zone');
		\ApiRoute::expose('note\Note');
		\ApiRoute::expose('note\Notebook');
		\ApiRoute::expose('payment\Method');
		\ApiRoute::expose('payment\Payment');
		\ApiRoute::expose('planning\Reminder');
		\ApiRoute::expose('plant\Family');
		\ApiRoute::expose('plant\Forecast');
		\ApiRoute::expose('plant\PlantGlobal');
		\ApiRoute::expose('plant\Plant');
		\ApiRoute::expose('plant\Size');
		\ApiRoute::expose('plant\Tag');
		\ApiRoute::expose('plant\VarietyGlobal');
		\ApiRoute::expose('plant\Variety');
		\ApiRoute::expose('product\Category');
		\ApiRoute::expose('product\Product');
		\ApiRoute::expose('product\Stock');
		\ApiRoute::expose('product\Unit');
		\ApiRoute::expose('proof\Proof');
		\ApiRoute::expose('selling\CompositionItem');
		\ApiRoute::expose('selling\Composition');
		\ApiRoute::expose('selling\Configuration');
		\ApiRoute::expose('selling\CustomerGroup');
		\ApiRoute::expose('selling\Customer');
		\ApiRoute::expose('selling\Grid');
		\ApiRoute::expose('selling\History');
		\ApiRoute::expose('selling\Invoice');
		\ApiRoute::expose('selling\Item');
		\ApiRoute::expose('selling\MarketDevice');
		\ApiRoute::expose('selling\MarketSaleItem');
		\ApiRoute::expose('selling\MarketSaleUnsealed');
		\ApiRoute::expose('selling\MarketSale');
		\ApiRoute::expose('selling\Market');
		\ApiRoute::expose('selling\Sale');
		\ApiRoute::expose('selling\SharedSale');
		\ApiRoute::expose('sequence\Crop');
		\ApiRoute::expose('sequence\Flow');
		\ApiRoute::expose('sequence\Sequence');
		\ApiRoute::expose('sequence\Slice');
		\ApiRoute::expose('series\Comment');
		\ApiRoute::expose('series\Cultivation');
		\ApiRoute::expose('series\Harvest');
		\ApiRoute::expose('series\Place');
		\ApiRoute::expose('series\Series');
		\ApiRoute::expose('series\Slice');
		\ApiRoute::expose('series\Task');
		\ApiRoute::expose('series\Timesheet');
		\ApiRoute::expose('shop\Date');
		\ApiRoute::expose('shop\Department');
		\ApiRoute::expose('shop\Point');
		\ApiRoute::expose('shop\Range');
		\ApiRoute::expose('shop\Share');
		\ApiRoute::expose('shop\Shop');
		\ApiRoute::expose('structure\Configuration');
		\ApiRoute::expose('structure\Invite');
		\ApiRoute::expose('structure\Member');
		\ApiRoute::expose('structure\Production');
		\ApiRoute::expose('structure\Role');
		\ApiRoute::expose('structure\Structure');
		\ApiRoute::expose('structure\System');
		\ApiRoute::expose('thirdParty\ThirdParty');
		\ApiRoute::expose('toolbox\EquipmentReading');
		\ApiRoute::expose('toolbox\Equipment');
		\ApiRoute::expose('toolbox\FertilizationCrop');
		\ApiRoute::expose('toolbox\FertilizationMaterial');
		\ApiRoute::expose('toolbox\FertilizationSource');
		\ApiRoute::expose('toolbox\Gauge');
		\ApiRoute::expose('toolbox\MaintenanceDone');
		\ApiRoute::expose('toolbox\Maintenance');
		\ApiRoute::expose('toolbox\Rain');
		\ApiRoute::expose('toolbox\WaterMeter');
		\ApiRoute::expose('toolbox\WaterReading');
		\ApiRoute::expose('user\User');
		\ApiRoute::expose('vat\Declaration');
		\ApiRoute::expose('work\Action');
		\ApiRoute::expose('work\Category');
		\ApiRoute::expose('work\Method');
		\ApiRoute::expose('work\PhytoProduct');
		\ApiRoute::expose('work\PhytoUsage');
		\ApiRoute::expose('work\Supplier');
		\ApiRoute::expose('work\Tool');
 }
);
?>
