<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';
require_once __DIR__.'/../../shop/test/ShareFixture.php';

/**
 * Le banc d'attaque des ventes (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture de `selling` qui désigne un élément, posée par un geste de `ModulePage` ou rejouée par `POSTS`, contre un
 * élément de F1 joué par l'administrateur de F2.
 *
 * Lancement : dev/test package=selling file=AttackBench
 */
class AttackBenchTest extends MarketDeviceDraftFixtureTest {

	// Le banc surcharge getInput() et fabricate() pour ses saisies et son terminal propres, et rend la main au trait ensuite
	use \structure\AttackBenchFixture {
		getInput as getInputOfBench;
		fabricate as fabricateOfBench;
	}
	use \structure\AttackBenchSecondFixture;
	use \shop\ShareFixture;

	/**
	 * Ce que la fabrique a posé sous l'élément de la route, et que `INPUTS` désigne par son nom : nom => identifiant.
	 * Rien ne le vide entre deux routes : une route dont la fabrique ne pose pas ce nom posterait celui de la précédente.
	 */
	private array $under = [];

	const PAGES = ['commercialisation/selling/page'];

	/**
	 * Les modules dont le banc sait fabriquer un élément, chacun rejoué par sa méthode. Un module que l'inventaire
	 * trouve hors de cette liste et de `UNCOVERED` fait échouer `testInventory()`.
	 */
	const MODULES = [
		\structure\Structure::class,
		Archive::class,
		Campaign::class,
		Configuration::class,
		Customer::class,
		CustomerGroup::class,
		Grid::class,
		\product\Product::class,
		Invoice::class,
		Item::class,
		MarketDevice::class,
		MarketDeviceSetAside::class,
		Pdf::class,
		Sale::class,
	];

	const UNCOVERED = [
		\plant\Plant::class => 'sa seule route, plant:analyze, garde la structure en tête de l\'action (canAnalyzeCommercialisation) et cherche l\'espèce dans la base de la structure : la fabriquer ferait jouer tout le banc sous la base de A et par son lecteur, quand les autres modules sont de la base commune, et le banc de production ne lit pas ce fichier',
	];

	/**
	 * Les routes dont l'élément n'est pas celui de la fabrique de son module : les gestes de la caisse portent sur un
	 * marché en vente, ou sur une vente de ce marché.
	 */
	const ELEMENTS = [
		'selling/campaign:downloadAttachment' => 'campaignWithAttachment',
		'selling/item:createIngredient' => 'itemBasket',
		'selling/item:doCreateIngredient' => 'itemBasket',
		'selling/item:updateIngredient' => 'itemBasket',
		'selling/item:doUpdateIngredient' => 'itemBasket',
		'selling/item:doDeleteIngredient' => 'itemBasket',
		'selling/item:doUncustomize' => 'itemBasket',
		'selling/item:doUpdateMerchant' => 'saleConfirmedWithItem',
		'selling/market:/vente/{id}/marche' => 'market',
		'selling/market:/vente/{id}/marche/articles' => 'market',
		'selling/market:/vente/{id}/marche/configuration' => 'market',
		'selling/market:/vente/{id}/marche/postes' => 'marketWithDeviceReturned',
		'selling/market:/vente/{id}/marche/vente/{subId}' => 'marketWithSale',
		'selling/market:/vente/{id}/marche/ventes' => 'market',
		'selling/market:/vente/{id}/marche/encours/{subId}' => 'marketWithDraftUnderCut',
		'selling/market:/caisse/{id@int}/' => 'marketWithDevice',
		'selling/market:/caisse/{id@int}/articles' => 'marketWithDevice',
		'selling/market:/caisse/{id@int}/configuration' => 'marketWithDevice',
		'selling/market:/caisse/{id@int}/postes' => 'marketWithDevice',
		'selling/market:/caisse/{id@int}/vente/{subId@int}' => 'marketWithDeviceSale',
		'selling/market:/caisse/{id@int}/ventes' => 'marketWithDevice',
		'selling/market:/caisse/{id@int}/encours/{subId@int}' => 'marketWithDraft',
		'selling/market:sales' => 'marketWithDevice',
		'selling/market:sale' => 'marketWithDeviceSale',
		'selling/market:shared' => 'marketWithDraft',
		'selling/market:close' => 'market',
		'selling/market:doPoint' => 'market',
		'selling/market:doPointAfterPaid' => 'market',
		'selling/market:doUpdateTerminalMethod' => 'market',
		'selling/market:doAttachGap' => 'marketWithGap',
		'selling/market:doClose' => 'market',
		'selling/market:doRecordDraft' => 'market',
		'selling/market:doUpdatePrices' => 'market',
		'selling/market:doCreateSale' => 'market',
		'selling/market:doFillPaymentMethod' => 'marketSale',
		'selling/market:doUpdatePaymentMethod' => 'marketSaleWithPayment',
		'selling/market:doPaidMarketSale' => 'marketSale',
		'selling/market:doNotPaidMarketSale' => 'marketSaleWithCustomer',
		'selling/market:doUpdateSale' => 'marketSale',
		'selling/market:doStepSale' => 'marketSale',
		'selling/market:doDelete' => 'marketSale',
		'selling/market:doCloseTicket' => 'marketSaleDelivered',
		'selling/market:sendTicket' => 'marketSaleDelivered',
		'selling/market:printTicket' => 'marketSaleClosed',
		'selling/market:doSendTicket' => 'marketSale',
		'selling/sale:updateDiscount' => 'marketSale',
		'selling/sale:doUpdateDiscount' => 'marketSale',
		'selling/sale:updateShop' => 'saleConfirmed',
		'selling/sale:doAssociateShop' => 'saleConfirmed',
		'selling/sale:doDissociateShop' => 'saleInShop',
		'selling/sale:doRound' => 'marketSaleRound',
		'selling/sale:/@module/selling/Sale/quick' => 'saleConfirmed',
		'selling/sale:/@module/selling/Sale/doQuick' => 'saleConfirmed',
		'selling/marketDevice:doDeclareLost' => 'marketDeviceClosed',
		'selling/marketDevice:doResumeWithCheckout' => 'setAsideCard',
		'selling/invoice:updatePayment' => 'invoiceGenerated',
		'selling/invoice:doUpdatePaymentCollection' => 'invoiceGenerated',
		'selling/invoice:doUpdateNeverPaid' => 'invoiceGenerated',
		'selling/invoice:doDeletePaymentCollection' => 'invoiceGenerated',
		'selling/sale:updateOverpaid' => 'saleOverpaid',
		'selling/sale:doUpdateOverpaid' => 'saleOverpaid',
		'selling/invoice:updateOverpaid' => 'invoiceOverpaid',
		'selling/invoice:doUpdateOverpaid' => 'invoiceOverpaid',
	];

	/**
	 * Ce que le témoin doit poster de plus pour passer les contrôles de la page, et que B poste aussi : une valeur, ou
	 * un module dont un élément neuf de A est posé. Une facture qui se crée porte son statut, sans lequel `build()` lève
	 * une `TypeError` au lieu de refuser le champ.
	 */
	const INPUTS = [
		'selling/invoice:doCreate' => ['status' => Invoice::DRAFT],
		'selling/invoice:doCreateDeposit' => ['status' => Invoice::DRAFT],
		'selling/invoice:doCreateMonthly' => ['status' => Invoice::DRAFT],
		'selling/sale:doUpdateOverpaid' => ['overpaidAllocation' => Sale::GAP],
		'selling/invoice:doUpdateOverpaid' => ['overpaidAllocation' => Sale::GAP],
		'selling/configuration:doUpdateVat' => ['defaultVat' => 'vat', 'defaultVatShipping' => 'vat'],
		'selling/customer:doMerge' => ['kept' => Customer::class],
		'selling/customer:mergeCompose' => ['kept' => Customer::class],
		'selling/customer:doUpdateGroupAssociateCollection' => ['group' => CustomerGroup::class],
		'selling/customer:doUpdateGroupDissociateCollection' => ['group' => CustomerGroup::class],
		'selling/item:createIngredient' => ['product' => \product\Product::class],
		'selling/item:doCreateIngredient' => ['product' => \product\Product::class, 'number' => 1],
		'selling/item:updateIngredient' => ['ingredient' => 'ingredient'],
		'selling/item:doUpdateIngredient' => ['ingredient' => 'ingredient', 'number' => 2],
		'selling/item:doDeleteIngredient' => ['ingredient' => 'ingredient'],
		'selling/item:doUpdateMerchant' => [
			'type' => ['itemOfSale' => 'standalone'],
			'locked' => ['itemOfSale' => Item::PRICE],
			'number' => ['itemOfSale' => 2],
			'unitPrice' => ['itemOfSale' => 3],
			'unitPriceDiscount' => ['itemOfSale' => ''],
			'price' => ['itemOfSale' => ''],
		],
		'selling/market:doUpdateSale' => [
			'type' => ['itemOfMarket' => 'parent'],
			'locked' => ['itemOfMarket' => Item::PRICE],
			'number' => ['itemOfMarket' => 2],
			'unitPrice' => ['itemOfMarket' => 3],
			'unitPriceDiscount' => ['itemOfMarket' => ''],
			'price' => ['itemOfMarket' => ''],
		],
		'selling/market:doStepSale' => ['step' => 1, 'item' => 'itemOfMarket'],
		'selling/market:doFillPaymentMethod' => ['paymentMethod' => 'method'],
		'selling/market:doUpdatePaymentMethod' => ['action' => 'update', 'payment' => 'paymentOfSale', 'paymentMethod' => 'methodOther'],
		'selling/market:doAttachGap' => ['payment' => 'paymentOfMarket'],
		'selling/market:/vente/{id}/marche/vente/{subId}' => ['subId' => 'saleOfMarket'],
		'selling/market:/caisse/{id@int}/vente/{subId@int}' => ['subId' => 'saleOfMarket'],
		'selling/market:sale' => ['subId' => 'saleOfMarket'],
		'selling/market:/vente/{id}/marche/encours/{subId}' => ['subId' => 'draftOfMarket'],
		'selling/market:/caisse/{id@int}/encours/{subId@int}' => ['subId' => 'draftOfMarket'],
		'selling/market:shared' => ['subId' => 'draftOfMarket'],
		'selling/sale:doAssociateShop' => ['shopDate' => 'shopDate'],
		'selling/campaign:getLimits' => ['date' => '2026-01-15 10:00:00'],
		'selling/index:entry' => ['action' => 'write'],
		'selling/index:/ferme/{id}/analyses/ventes/variantesAi' => ['product' => 'productFamily'],
		'selling/marketDevice:grid' => ['customer' => Customer::class],
		'selling/item:updateAccountNumber' => ['ids' => 'itemName'],
		'selling/customer:getGroupField' => ['type' => Customer::PRIVATE],
		'selling/customer:getGroupFieldCreate' => ['type' => Customer::PRIVATE],
		'selling/customerGroup:query' => ['type' => CustomerGroup::PRIVATE],
		'selling/sale:getBasketReplacement' => ['basket' => 'basket'],
		'selling/sale:getCompositionDate' => ['compositionOf' => 'basket'],
		'selling/sale:createComposition' => ['catalog' => 'catalog'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. Les routes de collection d'une `Page`
	 * nue ouvrent `ids[]` par `connectByIds()` ; celles de la caisse sur appareil lisent le marché dans `market`, et le
	 * rendu d'un poste son `id` ; les lectures servies en POST (recherche, champ), la fiche client désignée ou la
	 * structure postée.
	 */
	const POSTS = [
		'selling/invoice:doDeleteCollection' => [Invoice::class, 'ids'],
		'selling/invoice:doReminderFirstCollection' => ['invoiceGenerated', 'ids'],
		'selling/invoice:doReminderSecondCollection' => ['invoiceGenerated', 'ids'],
		'selling/invoice:doSendEmailCollection' => ['invoiceGenerated', 'ids'],
		'selling/invoice:doSendInvoicingCollection' => ['invoiceGenerated', 'ids'],
		'selling/invoice:doUpdateCanceledCollection' => ['invoiceGenerated', 'ids'],
		'selling/invoice:doUpdateConfirmedCollection' => [Invoice::class, 'ids'],
		'selling/invoice:doUpdatePaymentNotPaidCollection' => ['invoiceGenerated', 'ids'],
		'selling/invoice:doUpdatePaymentStatusCollection' => ['invoiceNotPaid', 'ids'],
		'selling/invoice:downloadCollection' => ['invoiceGenerated', 'ids'],
		'selling/sale:doDeleteCollection' => ['saleConfirmed', 'ids'],
		'selling/sale:doUpdateCanceledCollection' => [Sale::class, 'ids'],
		'selling/sale:doUpdateConfirmedCollection' => [Sale::class, 'ids'],
		'selling/sale:doUpdateDeliveredCollection' => ['saleConfirmed', 'ids'],
		'selling/sale:doUpdateDraftCollection' => ['saleConfirmed', 'ids'],
		'selling/sale:doUpdatePaymentNotPaidCollection' => ['saleConfirmed', 'ids'],
		'selling/sale:doUpdatePaymentStatusCollection' => ['saleNotPaid', 'ids'],
		'selling/sale:doUpdatePreparedCollection' => ['saleConfirmed', 'ids'],
		'selling/sale:doUpdateSellingCollection' => ['marketConfirmed', 'ids'],
		'selling/sale:downloadCsvCollection' => [Sale::class, 'ids'],
		'selling/sale:downloadPdfCollection' => [Sale::class, 'ids'],
		'selling/marketDevice:doPointAfterPaid' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doPullDraft' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doReplacePayment' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doReturn' => [MarketDevice::class, 'id'],
		'selling/marketDevice:doSend' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doSendNotPaid' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doSetAsideRefused' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doShareDrafts' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doTake' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doTicket' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doTicketEmail' => ['marketWithDevice', 'market'],
		'selling/marketDevice:doTransferDraft' => ['marketWithDevice', 'market'],
		'selling/customer:getGroupField' => [Customer::class, 'id'],
		'selling/customer:getGroupFieldCreate' => ['structureA', 'structure'],
		'selling/customer:query' => ['structureA', 'structure'],
		'selling/customerGroup:query' => ['structureA', 'structure'],
		'selling/invoice:query' => ['structureA', 'structure'],
		'selling/invoice:doCreateMonthly' => ['structureA', 'structure'],
		'selling/invoice:doReminderFirstAll' => ['structureA', 'structure'],
		'selling/invoice:doReminderSecondAll' => ['structureA', 'structure'],
		'selling/sale:doCreateCollection' => ['structureA', 'structure'],
		'selling/item:doCreateCollection' => ['saleConfirmed', 'sale'],
	];

	/** La page lit son élément sur la structure postée : avec `structure` à B, B lit ce qui est à lui. */
	const ATTACK_A_ONLY = [
		'selling/customerGroup:manage' => 'les groupes de clients de la structure postée, que canManage borne',
		'selling/order:/commandes/professionnels/{structure}' => 'la fiche client du compte connecté dans la structure de l\'adresse, que isPro borne',
		'selling/customer:getGroupFieldCreate' => 'le champ des groupes d\'une fiche neuve de la structure postée, que canWriteSelling borne',
		'selling/customer:query' => 'les fiches client de la structure postée, que canWrite borne',
		'selling/customerGroup:query' => 'les groupes de clients de la structure postée, que canWrite borne',
		'selling/invoice:query' => 'les fiches client de la structure postée, que canSelling borne',
		'selling/invoice:doCreateMonthly' => 'les factures mensuelles se créent dans la structure postée, que canManage borne',
		'selling/invoice:doReminderFirstAll' => 'les relances partent des factures de la structure postée, que canManage borne',
		'selling/invoice:doReminderSecondAll' => 'les relances partent des factures de la structure postée, que canManage borne',
		'selling/sale:doCreateCollection' => 'les ventes se créent dans la structure postée, que canSelling borne',
		'selling/archives:doCreate' => 'l\'archive se crée dans la structure postée, que canCreate borne',
		'selling/campaign:doCreate' => 'la campagne se crée dans la structure postée, que canCreate borne',
		'selling/customer:doCreate' => 'la fiche client se crée dans la structure postée, que canCreate borne',
		'selling/customerGroup:doCreate' => 'le groupe de clients se crée dans la structure postée, que canCreate borne',
		'selling/grid:doCreate' => 'la grille de prix se crée dans la structure postée, que canCreate borne',
		'selling/sale:doCreate' => 'la vente se crée dans la structure postée, que canCreate borne',
	];

	/** Les routes d'élément que le banc ne rejoue pas, avec la raison. */
	const EXCEPTIONS = [
		'selling/admin/externalRegister:index' => 'ne désigne aucun élément : le registre des documents de vente de toutes les structures, que l\'équipe lit par construction et que validateSuper() ferme aux autres ; `id` y filtre la recherche',
		'selling/configuration:updateOrderForm' => 'ne désigne aucun élément lu : une redirection permanente qui ne lit aucune ligne et passe `id` à updateDocuments, que le banc rejoue comme lecture',
		'selling/configuration:updateDeliveryNote' => 'ne désigne aucun élément lu : une redirection permanente qui ne lit aucune ligne et passe `id` à updateDocuments, que le banc rejoue comme lecture',
		'selling/configuration:updateInvoice' => 'ne désigne aucun élément lu : une redirection permanente qui ne lit aucune ligne et passe `id` à updateDocuments, que le banc rejoue comme lecture',
		'selling/order:/commandes/particuliers' => 'ne désigne aucun élément : les commandes du compte connecté, lues sur ses propres fiches client (CustomerLib::getPrivateByUser()), sans entrée qui désigne',
		'selling/order:/factures/particuliers' => 'ne désigne aucun élément : les factures du compte connecté, lues sur ses propres fiches client (CustomerLib::getPrivateByUser()), sans entrée qui désigne',
		'selling/market:/caisse/coquille' => 'ne désigne aucun élément : la coquille de la caisse sur appareil, servie sans session, que seule la version du serveur ouvre',
		'selling/market:/caisse/service-worker.js' => 'ne désigne aucun élément : le script du service worker de la caisse, servi sans session',
		'selling/mobile:/caisse-mobile/oauth' => 'ne désigne aucun élément : la page de retour de la connexion de la caisse mobile, qui ne lit rien',
		'selling/wellKnown:/.well-known/apple-app-site-association' => 'ne désigne aucun élément : un fichier fixe du domaine, pour iOS',
		'selling/wellKnown:/.well-known/assetlinks.json' => 'ne désigne aucun élément : un fichier fixe du domaine, pour Android',
	];

	/**
	 * Les routes qui reçoivent un POST hors des gestes de `ModulePage`, rangées par la raison qui les laisse hors du
	 * banc et le lot qui les prendra. `testInventory()` échoue sur une route qui n'y est pas.
	 */
	const OUTSIDE = [];

	/** Les brèches ouvertes, route => ce qui passe. Chacune se corrige dans un lot à part. */
	const BREACHES = [];

	/** Les routes dont le témoin est refusé, route => la raison : le refus fait à B n'y prouve rien. */
	const UNJUDGED = [
		'selling/invoice:configureElectronicAddresses' => 'acceptDownload : une facture dont le PDF est rendu, que le banc ne génère pas, le rendu validant sa propre transaction',
		'selling/invoice:downloadInvoicing' => 'acceptDownloadInvoicing : une facture d\'un client professionnel prête pour la plateforme agréée, que F1 n\'a pas',
		'selling/pdf:/vente/{id}/justificatif' => 'acceptProof : un marché clos, dont le justificatif s\'imprime par le navigateur sans tête, que le banc ne lance pas',
		'selling/composition:/vente/{id}/ardoise' => 'acceptSlate : une composition à ardoise, que le décor de F1 ne pose pas',
		'selling/composition:/vente/{id}/ardoise:pdf' => 'acceptSlate : une composition à ardoise, que le décor de F1 ne pose pas',
		'selling/order:/factures/{id}/telecharger' => 'canCustomer : la facture se télécharge par le client connecté, que l\'administrateur de A n\'est pas ; la frontière entre clients est éprouvée par InvoiceCustomerDownload',
		'selling/invoice:doConfigureElectronicAddresses' => 'acceptDownload : une facture dont le PDF est rendu, que le banc ne génère pas, le rendu validant sa propre transaction',
		'selling/invoice:doSendInvoicing' => 'acceptSendInvoicing : une facture prête pour la plateforme agréée, que F1 n\'a pas',
		'selling/invoice:doCancelRefused' => 'acceptCancelRefused : une facture refusée par la plateforme agréée, que F1 n\'a pas',
		'selling/invoice:doSendInvoicingCollection' => 'acceptSendInvoicing : une facture prête pour la plateforme agréée, que F1 n\'a pas',
		'selling/invoice:downloadCollection' => 'acceptDownload : une facture dont le PDF est rendu, que le banc ne génère pas, le rendu validant sa propre transaction',
		'selling/admin/external:index' => 'validateSuper() : le refus du témoin est choisi par le banc, dont le témoin, administrateur de F1, n\'est pas de l\'équipe, et ne basculera pas tant que le banc n\'a pas de témoin de l\'équipe ; (a) et (b) n\'y éprouvent que validateSuper(), rien de la ligne du registre',
		'selling/admin/external:file' => 'validateSuper() : le refus du témoin est choisi par le banc, dont le témoin, administrateur de F1, n\'est pas de l\'équipe, et ne basculera pas tant que le banc n\'a pas de témoin de l\'équipe ; (a) et (b) n\'y éprouvent que validateSuper(), rien de la ligne du registre',
		'selling/compositionSale:panel' => 'le plan de composition de A, sa formule, sa semaine et le produit composé qu\'il vend, que le panneau exige : le plan et ses semaines vivent dans la base de A, que le banc ne fabrique pas, ses modules étant de la base commune ; (a) et (b) n\'y éprouvent que canManage de la structure de l\'adresse',
	];

	protected function getTransactionModel(): \ModuleModel {
		return Sale::model();
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : la page Paniers et sa synthèse, qui lisent la structure de l'adresse, ouvertes sur
	 * une structure qui a un panier actif, sans quoi le témoin ne verrait pas la page ; les pages de la structure de
	 * l'adresse, que `StructureLib::load()` ouvre à qui la lit (B, par G3) et que le droit de la route referme ; les pages
	 * qui lisent la structure postée ; la fiche d'un document du registre, réservée à l'équipe ; les lectures de la
	 * caisse sur appareil, sur le marché qu'elles reçoivent dans `market` ; les formulaires d'une vente, sur la vente ou
	 * sur la fiche client qu'ils reçoivent, et le règlement d'une sélection de ventes ou de factures.
	 *
	 * `variantesAi` désigne aussi un produit, qu'elle borne à la structure de l'adresse : l'attaque (b) y poste l'`id`
	 * de B (`getStructureFields()`) pour éprouver cette borne. La création de
	 * ventes n'est jouée que sur une fiche client (`customer`), pas sur un groupe ni une liste de fiches, et la
	 * facturation mensuelle que sans contrat d'AMAP (`contract`), qu'elle borne au producteur.
	 */
	protected static function getGetRoutes(): array {
		return [
			'selling/basket:/ferme/{id}/paniers' => ['structureWithBasket', 'id'],
			'selling/basket:/ferme/{id}/paniers/synthese' => ['structureWithBasket', 'id'],
			'selling/basket:/ferme/{id}/paniers/synthese/tous' => ['structureWithBaskets', 'id'],
			'selling/index:/ferme/{id}/ventes' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/ventes/particuliers' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/ventes/professionnels' => ['structureA', 'id'],
			'selling/index:entry' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/achats' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/caisse' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/clients' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/clients/particuliers' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/clients/professionnels' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/stocks' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/factures' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/etiquettes' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/archives' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/analyses/ventes' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/analyses/ventes/{year}/{category}' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/analyses/ventes/{year}/{category}/compare/{compare}' => ['structureA', 'id'],
			'selling/index:/ferme/{id}/analyses/ventes/variantesAi' => ['structureA', 'id'],
			'selling/campaign:/ferme/{id}/campagnes' => ['structureA', 'id'],
			'selling/customerGroup:manage' => ['structureA', 'structure'],
			'selling/order:/commandes/professionnels/{structure}' => ['structureWithProCustomer', 'structure'],
			'selling/admin/external:index' => ['externalRegister', 'id'],
			'selling/admin/external:file' => ['externalRegister', 'id'],
			'selling/marketDevice:ended' => ['marketWithDevice', 'market'],
			'selling/marketDevice:marketCancel' => ['marketWithDevice', 'market'],
			'selling/marketDevice:load' => ['marketWithDevice', 'market'],
			'selling/marketDevice:service' => ['marketWithDevice', 'market'],
			'selling/marketDevice:grid' => ['marketWithDevice', 'market'],
			'selling/marketDevice:shared' => ['marketWithDevice', 'market'],
			'selling/item:select' => ['saleConfirmed', 'sale'],
			'selling/item:create' => ['saleConfirmed', 'sale'],
			'selling/item:createCollection' => ['saleConfirmed', 'sale'],
			'selling/item:summary' => [Sale::class, 'ids'],
			'selling/item:updateAccountNumber' => ['structureA', 'structure'],
			'selling/invoice:createMonthly' => ['contractInvoicedOfLegalB', 'contract'],
			'selling/invoice:updatePaymentStatusCollection' => ['invoiceNotPaid', 'ids'],
			'selling/sale:createCollection' => ['customerOfVerifiedB', 'customer'],
			'selling/sale:getBasketReplacement' => ['customerOfVerifiedB', 'customers[]'],
			'selling/sale:getCompositionDate' => ['structureA', 'structure'],
			'selling/sale:createComposition' => ['structureA', 'structure'],
			'selling/sale:updatePaymentStatusCollection' => ['saleNotPaid', 'ids'],
			'selling/compositionSale:panel' => ['structureA', 'id'],
		];
	}

	/**
	 * Les créations dans la structure postée, et celles qui partent d'une fiche client de A (invitation, facture) ou d'un
	 * acompte réglé sur une vente de A (facture d'acompte).
	 */
	protected static function getCreateRoutes(): array {
		return [
			'selling/archives:doCreate' => ['structureA', 'structure'],
			'selling/campaign:doCreate' => ['structureA', 'structure'],
			'selling/customer:doCreate' => ['structureA', 'structure'],
			'selling/customerGroup:doCreate' => ['structureA', 'structure'],
			'selling/grid:doCreate' => ['structureA', 'structure'],
			'selling/sale:doCreate' => ['structureA', 'structure'],
			'selling/customerInvite:doCreate' => [Customer::class, 'customer'],
			'selling/invoice:doCreate' => [Customer::class, 'customer'],
			'selling/invoice:doCreateDeposit' => ['paymentDeposit', 'payment'],
		];
	}

	/** Les témoins arrêtés dans l'action, avec ce qui leur manque pour aller au bout. */
	protected static function getWitnessStopped(): array {
		return [
			'selling/archives:get' => 'état : l\'archive du décor n\'est pas signée ; signée, la page fermerait les tampons de sortie du test et écrirait un zip sur le disque',
			'selling/invoice:createMonthly' => 'état : le contrat du décor n\'a ni période commencée ni souscription facturée, sans quoi aucun `period` ne vaut',
			'selling/market:doSendTicket' => 'extérieur : sur une vente encaissée, le ticket se rend par un appel distant puis part par e-mail',
			'selling/market:doPoint' => 'extérieur : le pointage demande un compte de terminal chez le prestataire',
			'selling/market:doUpdateTerminalMethod' => 'extérieur : `payments` n\'est pas posté, et le passage à la carte demande un compte de terminal chez le prestataire',
			'selling/pdf:/pdf/{id}' => 'état : le document du décor n\'a pas de PDF rendu, que la page lit dans le stockage de fichiers, hors de la transaction du test',
			'selling/pdf:/vente/{id}/facture-origine' => 'état : la vente du décor ne vient pas d\'un document importé, dont la page lit le fichier dans le stockage, hors de la transaction du test',
			'selling/sale:doGenerateDocument' => 'extérieur : un `type` posté ferait rendre le PDF par un appel distant',
			'selling/sale:doSendDocument' => 'extérieur : un `type` posté ferait partir le document par e-mail',
		];
	}

	/** Les factures, l'export et les étiquettes rendent une page vide, sans demander leur rendu à www.dev (`PdfLib::setBlank()`). */
	public function setUp(): void {

		parent::setUp();

		\main\PdfLib::setBlank(TRUE);

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		\main\PdfLib::setBlank(FALSE);

		// La coupure de createMarketWithDraftUnderCut() vit dans le processus, et passerait aux classes suivantes
		SellingSetting::setMarketDeviceActive(TRUE);

		parent::tearDown();

		// L'arrondi que pose createMarketSaleRound() part avec la transaction, pas avec la configuration mémoïsée
		ConfigurationLib::forgetAll();

		$this->setTerminal(NULL);

	}

	/** Le terminal de `createMarketWithGap()` ne sert que les rejeux de sa route : la fabrique suivante rend celui de l'installation. */
	protected function fabricate(string $element): \Element {

		$this->setTerminal(NULL);

		return $this->fabricateOfBench($element);

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testStructure(): void {
		$this->attackModule(\structure\Structure::class);
	}

	public function testArchive(): void {
		$this->attackModule(Archive::class);
	}

	public function testCampaign(): void {
		$this->attackModule(Campaign::class);
	}

	public function testConfiguration(): void {
		$this->attackModule(Configuration::class);
	}

	public function testCustomer(): void {
		$this->attackModule(Customer::class);
	}

	public function testCustomerGroup(): void {
		$this->attackModule(CustomerGroup::class);
	}

	public function testGrid(): void {
		$this->attackModule(Grid::class);
	}

	public function testProduct(): void {
		$this->attackModule(\product\Product::class);
	}

	public function testInvoice(): void {
		$this->attackModule(Invoice::class);
	}

	public function testItem(): void {
		$this->attackModule(Item::class);
	}

	public function testMarketDevice(): void {
		$this->attackModule(MarketDevice::class);
	}

	public function testMarketDeviceSetAside(): void {
		$this->attackModule(MarketDeviceSetAside::class);
	}

	public function testPdf(): void {
		$this->attackModule(Pdf::class);
	}

	public function testSale(): void {
		$this->attackModule(Sale::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected static function getSecondElements(): array {

		// La date d'une boutique où la structure n'entre pas
		$date = ['commercialisation/selling/lib/Sale.l.php', 'Date out of the shops of the structure'];

		return [
			'selling/campaign:doCreate' => [
				'sourceShop' => ['commercialisation/selling/page/campaign.p.php', '->validateShare($data->eStructure)'],
				'sourceGroup' => 'property structure',
				'attachment' => 'Campaign::attachment.owned',
			],
			'selling/customer:doCreate' => ['groups' => 'Customer::groups.owned'],
			'selling/customer:doMerge' => ['kept' => 'property structure'],
			// Les formulaires de création lisent le client, le groupe ou la composition qu'ils proposent dans la structure ouverte
			'selling/grid:create' => [
				'customer' => 'property structure',
				'group' => 'property structure',
			],
			'selling/sale:create' => [
				'customer' => 'property structure',
				'compositionOf' => 'property structure',
			],
			'selling/sale:createCollection' => [
				'group' => 'property structure',
				'customers' => 'property structure',
			],
			'selling/invoice:doCreateMonthly' => [
				'sales' => ['commercialisation/selling/lib/Invoice.l.php', '->validate(\'acceptInvoice\')'],
				'sales#mêlée' => [self::SECOND_MIXED, ['commercialisation/selling/lib/Invoice.l.php', '->validate(\'acceptInvoice\')']],
			],
			'selling/market:doUpdatePaymentMethod' => ['payment' => 'property sale'],
			'selling/sale:doAssociateShop' => [
				'shopDate' => $date,
				'shopDate#collective' => $date,
			],
			'selling/sale:doCreateCollection' => [
				'shopDate' => $date,
				'shopDate#collective' => $date,
				'customers' => 'Sale::customer.required',
				'customers#mêlée' => [self::SECOND_MIXED, 'Sale::customer.required'],
			],
			'selling/sale:doUpdateCustomer' => ['customer' => 'Sale::customer.required'],
		];

	}

	protected function createSecondInput(string $key, string $field): array {

		// En direct : les pages de vente demandent un pays vérifié par l'équipe et des informations légales, que F2 n'a pas, et
		// le formulaire jugerait un SIRET réel
		\structure\Structure::model()->update($this->eStructure, [
			'verifiedCountry' => TRUE,
			'legalName' => 'Structure du banc',
			'legalCity' => 'Clermont-Ferrand',
			'siret' => '00000005000017',
		]);

		return match($key) {
			'selling/campaign:doCreate' => $this->createCampaignInput($field),
			'selling/customer:doCreate' => [
				'category' => Customer::PRIVATE,
				'firstName' => 'Client',
				'lastName' => 'du banc '.uniqid(),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'groups' => [$this->createCustomerGroupBench()],
			],
			'selling/customer:doMerge' => ['id' => $this->createCustomerIndividual(), 'kept' => $this->createCustomerIndividual()],
			'selling/grid:create', 'selling/sale:createCollection' => match($field) {
				'customer' => ['customer' => $this->createCustomerIndividual()],
				'customers' => ['customers' => [$this->createCustomerIndividual()]],
				'group' => ['group' => $this->createCustomerGroupBench()],
			},
			'selling/sale:create' => match($field) {
				'customer' => ['customer' => $this->createCustomerIndividual()],
				'compositionOf' => ['compositionOf' => $this->createBasket()],
			},
			'selling/invoice:doCreateMonthly' => [
				'sales' => [$this->createSaleWithItem()],
				'date' => \Clock::date(),
				'dueDate' => '',
				'paymentCondition' => '',
				'header' => '',
				'footer' => '',
				'status' => Invoice::DRAFT,
			],
			'selling/market:doUpdatePaymentMethod' => $this->createPaymentMethodInput(),
			'selling/sale:doAssociateShop' => [
				'id' => $this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED]),
				'shopDate' => match($field) {
					'shopDate' => $this->createDateInShop(),
					'shopDate#collective' => $this->createDateInShopShared(),
				},
			],
			'selling/sale:doCreateCollection' => $this->createSalesInput($field),
			'selling/sale:doUpdateCustomer' => ['id' => $this->createSaleWithItem(), 'customer' => $this->createCustomerIndividual()],
		};

	}

	private function createCampaignInput(string $field): array {

		$email = 'banc-'.uniqid().'@example.org';
		\mail\ContactLib::autoCreate($this->eStructure, $email);

		return [
			'subject' => 'Campagne du banc',
			'content' => '<p>Banc</p>',
			'to' => [$email],
			'scheduledAt' => date('Y-m-d H:i:s', \Clock::shift('+2 days')),
		] + match($field) {
			'sourceShop' => ['source' => Campaign::SHOP, 'sourceShop' => $this->createShop('Boutique du banc '.uniqid())],
			'sourceGroup' => ['source' => Campaign::GROUP, 'sourceGroup' => $this->createCustomerGroupBench()],
			'attachment' => ['attachment' => $this->createAttachment()],
		};

	}

	private function createPaymentMethodInput(): array {

		$eSale = $this->createMarketSaleWithPayment();

		return [
			'id' => $eSale,
			'action' => 'update',
			'payment' => \payment\PaymentLib::getById($this->under['paymentOfSale']),
			'paymentMethod' => $this->getMethodOther(),
		];

	}

	private function createSalesInput(string $field): array {

		return [
			'customers' => [$this->createCustomerIndividual()],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED,
		] + match($field) {
			'shopDate' => ['shopDate' => $this->createDateInShop()],
			'shopDate#collective' => ['shopDate' => $this->createDateInShopShared()],
			default => [],
		};

	}

	/** Les lignes qui désignent le second élément : une campagne, une fiche, une vente. La vente facturée et le règlement changent eux-mêmes. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match(self::getPostedField($field)) {
			'sourceShop' => [Campaign::model()->whereSourceShop($eElement)->count()],
			'sourceGroup' => [Campaign::model()->whereSourceGroup($eElement)->count()],
			'attachment' => [Campaign::model()->whereAttachment($eElement)->count()],
			'groups' => [Customer::model()->where('JSON_CONTAINS(`groups`, \''.$eElement['id'].'\')')->count()],
			'kept' => [Customer::model()->whereMergedTo($eElement)->count()],
			'shopDate' => [Sale::model()->whereShopDate($eElement)->count()],
			'customer', 'customers' => [Sale::model()->whereCustomer($eElement)->count()],
			// Les formulaires de création n'écrivent rien
			'group', 'compositionOf' => [],
			'payment', 'sales' => [],
		};

	}

	/** Le taux de TVA du pays, que la configuration demande, se poste par son index (`getVat()`). */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'vat') {
			return $this->getVat();
		}

		// Ce que la fabrique de l'élément a posé sous lui, seul ou pour clé d'un champ d'articles
		if(is_string($value) and array_key_exists($value, $this->under)) {
			return $this->under[$value];
		}

		if(is_array($value)) {
			return array_combine(array_map(fn(int|string $key) => $this->under[$key] ?? $key, array_keys($value)), $value);
		}

		if($value === 'method') {
			return $this->getMethod()['id'];
		}

		if($value === 'methodOther') {
			return $this->getMethodOther()['id'];
		}

		if($value === 'shopDate') {
			return $this->fabricate($value)['id'];
		}

		// Le panier de A dont la route calcule le remplacement par sa composition
		if($value === 'basket') {
			return $this->fabricate($value)['id'];
		}

		// Le catalogue de A d'où « Composer un panier » choisit son panier
		if($value === 'catalog') {
			return $this->fabricate($value)['id'];
		}

		if($value === 'productFamily') {
			return $this->fabricate($value)['id'];
		}

		if($value === 'itemName') {
			return [$this->fabricate($value)['name']];
		}

		return $this->getInputOfBench($name, $value);

	}

	/**
	 * La caisse sur appareil refuse un compte sans le rôle de vente par un verdict que l'appareil lit, `denied`, dans
	 * la vue ou dans le json, et non par un 403 (`$acceptWrite` de `marketDevice.p.php`).
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		if($thrown instanceof \ViewAction) {
			return ((new \ReflectionProperty(\ViewAction::class, 'data')->getValue($thrown)->denied ?? FALSE) === TRUE);
		}

		if($thrown instanceof \JsonAction) {
			return ((new \ReflectionProperty(\JsonAction::class, 'data')->getValue($thrown)['denied'] ?? FALSE) === TRUE);
		}

		return FALSE;

	}

	/**
	 * Un geste de la caisse écrit sous le marché sans toucher à sa ligne : une vente, un poste, une vente en cours
	 * partagée ou mise de côté.
	 */
	protected function getTrace(\Element $eElement): array {

		// Le contenu d'un panier personnalisé s'écrit sur les lignes de ses produits, sous celle du panier
		if($eElement instanceof Item) {
			return [
				Item::model()->whereIngredientOf($eElement)->count(),
				Item::model()->whereIngredientOf($eElement)->getValue(new \Sql('SUM(number)', 'float'))
			];
		}

		if(($eElement instanceof Sale) === FALSE) {
			return [];
		}

		return [
			Sale::model()->whereMarketParent($eElement)->count(),
			MarketDevice::model()->whereMarket($eElement)->count(),
			MarketDeviceDraft::model()->whereMarket($eElement)->count(),
			MarketDeviceSetAside::model()->whereMarket($eElement)->count(),
		];

	}

	/**
	 * Les routes qui ouvrent la structure de l'adresse ou la structure postée, et y désignent un élément de A, rejouées en
	 * (b) sur F2, la structure de B : la famille de produits que l'analyse détaille, les libellés d'articles dont la page
	 * pose le numéro de compte, le catalogue d'où se compose un panier, le panier dont se calcule la composition.
	 */
	protected static function getStructureFields(): array {
		return [
			'selling/index:/ferme/{id}/analyses/ventes/variantesAi' => 'id',
			'selling/item:updateAccountNumber' => 'structure',
			'selling/sale:createComposition' => 'structure',
			'selling/sale:getCompositionDate' => 'structure',
		];
	}

	/**
	 * La famille de A et les libellés de A se cherchent dans la structure de l'adresse ou dans la base de la structure
	 * postée, et leur absence se dit par un refus d'état qui ne nomme pas l'élément, reconnu à sa ligne dans la page.
	 */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		return match($key) {
			'selling/index:/ferme/{id}/analyses/ventes/variantesAi' => (
				$thrown instanceof \NotExpectedAction and
				$this->isThrownAt($thrown, 'commercialisation/selling/page/index.p.php', 'is not a family of this structure')
			),
			'selling/item:updateAccountNumber' => (
				$thrown instanceof \NotExpectedAction and
				$this->isThrownAt($thrown, 'commercialisation/selling/page/item.p.php', 'Unknown items to update')
			),
			default => FALSE,
		};

	}

	/**
	 * Un élément neuf de A pour un module ou une variante de `ELEMENTS`, posé par les fabriques du décor commun.
	 */
	protected function createElement(string $element): \Element {

		// Une route s'ouvre hors de la coupure que createMarketWithDraftUnderCut() a posée pour la précédente
		SellingSetting::setMarketDeviceActive(TRUE);

		return match($element) {
			\structure\Structure::class, 'structureA' => $this->eStructure,
			'structureWithProCustomer' => $this->createStructureWithProCustomer(),
			'customerOfVerifiedB' => $this->createCustomerOfVerifiedB(),
			'contractInvoicedOfLegalB' => $this->createContractInvoicedOfLegalB(),
			'externalRegister' => $this->createExternalRegister(),
			'structureWithBasket' => $this->createStructureWithBasket(),
			'structureWithBaskets' => $this->createStructureWithBaskets(),
			'itemBasket' => $this->createItemBasket(),
			'basket' => $this->createBasket(),
			'catalog' => $this->createCatalogBench(),
			'productFamily' => $this->createProductFamily(),
			'itemName' => $this->createItemWithoutAccount(),
			Archive::class => $this->createArchiveUnsigned(),
			Configuration::class => Configuration::model()
				->select('id')
				->whereStructure($this->eStructure)
				->get(),
			Customer::class => $this->createCustomerIndividual(),
			CustomerGroup::class => $this->createCustomerGroupBench(),
			Grid::class => $this->createGrid(),
			\product\Product::class => $this->createProduct('Produit du banc '.uniqid()),
			Campaign::class => $this->createCampaign(),
			'campaignWithAttachment' => $this->createCampaign($this->createAttachment()),
			Sale::class => $this->createSaleWithItem(),
			'saleConfirmedWithItem' => $this->createSaleWithItem(['preparationStatus' => Sale::CONFIRMED]),
			'saleConfirmed' => $this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED]),
			Item::class => $this->createItem($this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED]))->first(),
			Invoice::class => $this->createInvoice(Invoice::DRAFT),
			'invoiceGenerated' => $this->createInvoice(Invoice::GENERATED),
			Pdf::class => $this->createOrderForm(),
			MarketDevice::class => $this->takeService($this->createMarket(['preparationStatus' => Sale::SELLING]), 'banc'.uniqid()),
			MarketDeviceSetAside::class => $this->createSetAside(MarketDeviceSetAside::SERVICE_RETURNED),
			'setAsideCard' => $this->createSetAside(MarketDeviceSetAside::CARD_UNPAID),
			'marketDeviceClosed' => $this->createMarketDeviceClosed(),
			'market' => $this->createMarketOnline(),
			'marketWithGap' => $this->createMarketWithGap(),
			'marketConfirmed' => $this->createMarket(['preparationStatus' => Sale::CONFIRMED]),
			'marketWithDevice' => $this->createMarketWithDevice('banc'.uniqid()),
			'saleNotPaid' => $this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED, 'paymentStatus' => Sale::NOT_PAID]),
			'invoiceNotPaid' => $this->createInvoice(Invoice::GENERATED, Sale::NOT_PAID),
			'saleOverpaid' => $this->createOverpaid($this->createSaleWithItem(['preparationStatus' => Sale::CONFIRMED])),
			'invoiceOverpaid' => $this->createOverpaid($this->createInvoice(Invoice::GENERATED)),
			'marketWithSale' => $this->createMarketWithSale(),
			'marketWithDeviceReturned' => $this->createMarketWithDeviceReturned(),
			'marketWithDeviceSale' => $this->createMarketWithDeviceSale(),
			'marketWithDraft' => $this->createMarketWithDraft(),
			'marketWithDraftUnderCut' => $this->createMarketWithDraftUnderCut(),
			'saleInShop' => $this->createSaleInShop(),
			'shopDate' => $this->createDateInShop(),
			'marketSale' => $this->createMarketSale(),
			'marketSaleDelivered' => $this->createMarketSaleDelivered(),
			'marketSaleRound' => $this->createMarketSaleRound(),
			'marketSaleWithCustomer' => $this->createMarketSaleWithCustomer(),
			'marketSaleWithPayment' => $this->createMarketSaleWithPayment(),
			'marketSaleClosed' => $this->createMarketSaleClosed(),
			'paymentDeposit' => $this->createPaymentDeposit(),
		};

	}

	/**
	 * La ligne d'un panier dans une vente confirmée, rattachée à la composition du jour, et personnalisée de deux
	 * produits : le dernier ne se retire pas (`ItemLib::deleteIngredient()`).
	 */
	private function createItemBasket(): Item {

		$eProductBasket = $this->createBasket();

		$eSaleComposition = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::COMPOSITION,
			'compositionOf' => $eProductBasket,
			'customer' => new Customer(),
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'deliveredAt' => \Clock::date(),
		]);

		SaleLib::create($eSaleComposition);

		$eSale = $this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED]);
		$eItem = $this->createItem($eSale, $eProductBasket, 1.0, 12.0)->first();

		// La composition se pose en direct : le formulaire de vente la rattache à la ligne, et le banc n'a besoin que
		// du rattachement, pas du contenu qu'elle copierait
		Item::model()->update($eItem, ['composition' => $eSaleComposition]);

		$eItem = ItemLib::getById($eItem['id']);
		$eItem['sale'] = SaleLib::getById($eSale['id']);

		ItemLib::createIngredient($eItem, $this->createProduct('Produit du panier du banc '.uniqid()), 1.0);
		ItemLib::createIngredient($eItem, $this->createProduct('Produit du panier du banc '.uniqid()), 1.0);

		$this->under['ingredient'] = Item::model()
			->whereIngredientOf($eItem)
			->getValue(new \Sql('MIN(id)', 'int'));

		return ItemLib::getById($eItem['id']);

	}

	private function createBasket(): \product\Product {

		return $this->createProduct('Panier du banc '.uniqid(), [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

	}

	private function createCatalogBench(): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue du banc '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		return $eCatalog;

	}

	private function createStructureWithBasket(): \structure\Structure {

		$this->createBasket();

		return $this->eStructure;

	}

	// La synthèse de tous les paniers n'existe qu'à partir de deux paniers actifs
	private function createStructureWithBaskets(): \structure\Structure {

		$this->createBasket();
		$this->createBasket();

		return $this->eStructure;

	}

	/**
	 * Une famille de produits de A, que l'analyse de ses déclinaisons exige : le compte de déclinaisons se pose en direct,
	 * la route ne lisant que lui, pas les déclinaisons elles-mêmes.
	 */
	private function createProductFamily(): \product\Product {

		$eProduct = $this->createProduct('Famille du banc '.uniqid());

		\product\Product::model()->update($eProduct, ['variants' => 2]);

		return $eProduct;

	}

	/**
	 * Une fiche client de A, quand la structure de B a son pays vérifié : la création de ventes refuse une structure
	 * qui ne l'a pas (`validateVerified()`), avant de lire la fiche, et l'attaque (b), où B poste sa structure, n'y
	 * éprouverait que l'état de B.
	 */
	private function createCustomerOfVerifiedB(): Customer {

		// En direct : le pays se vérifie par l'équipe, sur pièce, et le banc n'a besoin que de l'état vérifié, le temps de la transaction
		\structure\Structure::model()->update(\structure\StructureLib::getById(\structure\FixtureLib::F2), ['verifiedCountry' => TRUE]);

		return $this->createCustomerIndividual();

	}

	/**
	 * Un contrat d'AMAP de A, publié, que la facturation mensuelle lit dans `contract`, quand la structure de B a ses
	 * informations légales : la page refuse une structure qui ne les a pas (`validateLegalInfo()`), avant de lire le
	 * contrat, et l'attaque (b), où B poste sa structure, n'y éprouverait que l'état de B.
	 */
	private function createContractInvoicedOfLegalB(): \amap\Contract {

		// En direct : le banc n'a besoin que des informations légales de B, le temps de la transaction, et le
		// formulaire de la structure jugerait un SIRET réel
		\structure\Structure::model()->update(\structure\StructureLib::getById(\structure\FixtureLib::F2), [
			'legalName' => 'Structure du banc',
			'legalCity' => 'Clermont-Ferrand',
			'siret' => '00000005000017',
		]);

		$eProducer = new \amap\Producer([
			'amap' => $this->eStructure,
			'producer' => $this->eStructure,
			'user' => $this->eUserWitness,
		]);

		// Sans build() : il jugerait la structure choisie au formulaire d'invitation, que le banc fixe à A
		\amap\ProducerLib::create($eProducer);

		$eContract = new \amap\Contract([
			'producer' => $eProducer,
			'name' => 'Contrat du banc '.uniqid(),
			'profile' => \amap\Contract::SEASON_BASKET,
			'status' => \amap\Contract::OPEN,
			'source' => \amap\Contract::PRODUCER,
			'startAt' => date('Y-m-d', \Clock::shift('+7 days')),
			'endAt' => date('Y-m-d', \Clock::shift('+90 days')),
			'orderDelay' => 2,
		]);

		// Sans build() ni publish() : ils jugeraient la période saisie, les produits et les dates, et la facturation ne
		// demande que l'état publié (`Contract::acceptInvoice()`)
		\amap\ContractLib::create($eContract);

		return $eContract;

	}

	/**
	 * Un article de A sans numéro de compte, dans une vente, sous un libellé qu'aucun autre article ne porte : la page
	 * des numéros de compte reçoit des libellés, pas des identifiants.
	 */
	private function createItemWithoutAccount(): Item {

		$eSale = $this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED]);
		$eItem = $this->createItem($eSale, $this->createProduct('Article du banc '.uniqid()))->first();

		return Item::model()
			->select('id', 'name')
			->whereId($eItem['id'])
			->get();

	}

	/**
	 * A, où le témoin a une fiche client professionnelle, que sa page de commandes exige. Une fiche par structure et par
	 * compte : celle que le témoin aurait déjà dans A passe professionnelle, le temps de la transaction.
	 */
	private function createStructureWithProCustomer(): \structure\Structure {

		$eCustomer = CustomerLib::getByUserAndStructure($this->eUserWitness, $this->eStructure);

		if($eCustomer->empty()) {
			$eCustomer = $this->createCustomerIndividual(['user' => $this->eUserWitness]);
		}

		// En direct : un passage de particulier à professionnel par le Lib demanderait la raison sociale et l'adresse de facturation
		Customer::model()->update($eCustomer, ['type' => Customer::PRO, 'destination' => NULL]);

		return $this->eStructure;

	}

	/** Une ligne du registre des documents de vente de A, posée en direct comme le dépôt la pose, sans document lu. */
	private function createExternalRegister(): ExternalRegister {

		$eExternalRegister = new ExternalRegister([
			'structure' => $this->eStructure,
			'document' => random_int(1, 1000000000),
			'files' => 1,
			'fileType' => ExternalRegister::PHOTO,
			'depositedAt' => \Clock::datetime(),
			'status' => ExternalRegister::READING,
			'statusAt' => \Clock::datetime(),
		]);

		ExternalRegister::model()->insert($eExternalRegister);

		return $eExternalRegister;

	}

	private function createArchiveUnsigned(): Archive {

		$eArchive = new Archive([
			'structure' => $this->eStructure,
			'from' => \Clock::date(),
			'to' => \Clock::date(),
			'sha256' => str_repeat('0', 64),
			'csv' => '',
			'createdBy' => $this->eUserWitness,
		]);

		// Sans le Lib : ArchiveLib::create() signe l'archive, et c'est l'absence de signature qui arrête le témoin avant le zip
		Archive::model()->insert($eArchive);

		return $eArchive;

	}

	/** Un marché de la caisse en ligne et la vente qui l'y tient, que les pages d'une vente désignent sous lui. */
	private function createMarketWithSale(): Sale {

		$eSaleMarket = $this->createMarketOnline();

		$this->under['saleOfMarket'] = Sale::model()
			->whereMarketParent($eSaleMarket)
			->getValue('id');

		return $eSaleMarket;

	}

	/** Un marché de la caisse en ligne après l'essai d'un poste, rendu sans vente : sans lui, la page des postes y renvoie à la caisse. */
	private function createMarketWithDeviceReturned(): Sale {

		$eSaleMarket = $this->openMarket();

		$this->returnService($this->takeDevice($eSaleMarket, self::KEY), 0);

		$this->inStructure($this->eStructure, fn() => MarketLib::createFromMarket($this->getMarketWithChoice($eSaleMarket)));

		return $this->getMarketWithChoice($eSaleMarket);

	}

	/** Un marché tenu par un poste de caisse, et la vente que ce poste a envoyée. */
	private function createMarketWithDeviceSale(): Sale {

		$eSaleMarket = $this->createMarketWithDevice(self::KEY);

		$fw = new \FailWatch();

		$eSale = $this->createSaleFromDevice($eSaleMarket, self::KEY);

		$this->assertTrue($fw->ok(), 'vente envoyée du décor refusée : '.json_encode($fw->get()));

		$this->under['saleOfMarket'] = $eSale['id'];

		return $this->getMarketWithChoice($eSaleMarket);

	}

	/** Un marché tenu par un poste de caisse, et la vente en cours que ce poste partage. */
	private function createMarketWithDraft(): Sale {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$this->inStructure($this->eStructure, fn() => $this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]));

		$this->under['draftOfMarket'] = MarketDeviceDraft::model()
			->whereMarketDevice($eMarketDevice)
			->getValue('id');

		return $this->getMarketWithChoice($eSaleMarket);

	}

	/**
	 * Le même marché sous la coupure globale de la caisse sur appareil, posée après la prise du poste et gardée pour les
	 * rejeux de la route : un poste y tient le marché, et l'adresse de la caisse en ligne renvoie sinon à la sienne.
	 */
	private function createMarketWithDraftUnderCut(): Sale {

		$eSaleMarket = $this->createMarketWithDraft();

		SellingSetting::setMarketDeviceActive(FALSE);

		return $eSaleMarket;

	}

	/**
	 * La date d'une boutique collective de A. Sous F1, B ne l'a pas rejointe : `ShareLib::getStructureIdsByShopJoined()`
	 * l'écarte par la participation, et non par la propriété comme une boutique personnelle. Sous F2, B l'a rejointe et
	 * y vend, la boutique qui le tient n'acceptant pas de vente de sa propre structure (`Date::canCreateSale()`).
	 */
	private function createDateInShopShared(): \shop\Date {

		$eStructure = $this->eStructure;
		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		try {
			$eDate = $this->createDateInShop(TRUE);
		} finally {
			$this->eStructure = $eStructure;
			$this->setAdminOnline();
		}

		if($eStructure['id'] === \structure\FixtureLib::F2) {
			$this->joinAsProducer($eDate['shop'], $eStructure);
		}

		return $eDate;

	}

	/** Une date de livraison d'une boutique de A, où une vente de particulier peut entrer ; collective si `$shared`. */
	private function createDateInShop(bool $shared = FALSE): \shop\Date {

		$eDate = new \shop\Date([
			'shop' => $this->createShop('Boutique du banc '.uniqid(), $shared ? ['shared' => TRUE, 'hasPoint' => FALSE] : []),
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('-1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+2 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog',
		]);

		// Sans build() : il jugerait les dates saisies, que le banc fixe à des valeurs valides
		\shop\DateLib::create($eDate);

		return $eDate;

	}

	private function createSaleInShop(): Sale {

		$eDate = $this->createDateInShop();

		return $this->createSale($this->createCustomerIndividual(), [
			'preparationStatus' => Sale::CONFIRMED,
			'shop' => $eDate['shop'],
			'shopDate' => $eDate,
		]);

	}

	/**
	 * Une vente en cours d'un marché en vente, ouverte par le Lib que la caisse emprunte. Le marché a un article à la
	 * pièce, le seul que la caisse ajoute d'un pas.
	 */
	private function createMarketSale(): Sale {

		$eSaleMarket = $this->createMarketOnline();

		$this->under['itemOfMarket'] = $this->createItem($eSaleMarket, $this->createProduct('Produit du banc '.uniqid(), ['unit' => $this->getUnitPiece()]))->first()['id'];

		return $this->inStructure($this->eStructure, fn() => MarketLib::createFromMarket($eSaleMarket));

	}

	/** Une vente de marché payée à la caisse, que son premier ticket ferme. */
	private function createMarketSaleDelivered(): Sale {

		$eSale = $this->createMarketSaleWithPayment();

		$fw = new \FailWatch();

		$this->inStructure($this->eStructure, fn() => MarketLib::doPaidMarketSale($eSale));

		$this->assertTrue($fw->ok(), 'vente payée du décor refusée : '.json_encode($fw->get()));

		return SaleLib::getById($eSale['id']);

	}

	/** Une vente de marché d'une structure qui arrondit ses totaux, le temps de la transaction. */
	private function createMarketSaleRound(): Sale {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		return $this->createMarketSaleWithPayment();

	}

	/** Une vente de marché au nom d'un client, la seule qui sort de la caisse sans être payée. */
	private function createMarketSaleWithCustomer(): Sale {

		$eSale = $this->createMarketSale();

		$this->inStructure($this->eStructure, fn() => SaleLib::updateCustomer($eSale, $this->createCustomerIndividual()));

		return SaleLib::getById($eSale['id']);

	}

	/** Une vente de marché avec un article et son règlement, dont la caisse change le mode. */
	private function createMarketSaleWithPayment(): Sale {

		$eSale = $this->createMarketSale();

		$fw = new \FailWatch();

		$this->inStructure($this->eStructure, function() use($eSale) {

			MarketLib::stepSaleItem($eSale, $this->under['itemOfMarket'], 1);
			\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), $this->getMethod());

		});

		$this->assertTrue($fw->ok(), 'règlement du décor refusé : '.json_encode($fw->get()));

		$this->under['paymentOfSale'] = \payment\Payment::model()
			->whereSale($eSale)
			->getValue('id');

		return SaleLib::getById($eSale['id']);

	}

	/**
	 * Un marché en vente dont le règlement d'une vente fait face, chez le prestataire, à une transaction d'un autre
	 * montant. Le compte du prestataire est tenu par un double, posé après la fabrique et gardé pour les rejeux de la
	 * route : il rapproche le règlement posté, rend un pointage vide et une lecture de règlement sans paiement en ligne,
	 * et refuse tout autre appel. Le rapprochement lui-même s'éprouve avec un vrai compte, dans les tests du connecteur.
	 */
	private function createMarketWithGap(): Sale {

		$eSale = $this->createMarketSaleWithPayment();

		$this->under['paymentOfMarket'] = $this->under['paymentOfSale'];

		$this->setTerminal(self::getTerminalDouble());

		return SaleLib::getById($eSale['marketParent']['id']);

	}

	/** Le prestataire de terminal du banc, côté calcul et côté rendu, celui de l'installation avec `NULL`. */
	private function setTerminal(?string $provider): void {

		new \ReflectionProperty(\payment\TerminalLib::class, 'terminal')->setValue(NULL, ($provider === NULL) ? NULL : [$provider]);
		new \ReflectionProperty(\payment\TerminalUi::class, 'terminal')->setValue(NULL, ($provider === NULL) ? NULL : []);

	}

	/** @return class-string<\payment\TerminalProviderLib> */
	private static function getTerminalDouble(): string {

		return new class extends \payment\TerminalProviderLib {

			public static function isSentBySale(\selling\Sale $eSale): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function isSentBySales(\Collection $cSale): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function isSentByElement(\selling\Sale|\selling\Invoice $eElement): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function isSentByPayment(\payment\Payment $ePayment): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getSalesSent(\Collection $cSale): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function applyToElements(\Collection $cElement): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function applyToSale(\selling\Sale $eSale): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function applyToPreparation(\selling\Sale $eSale): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getPromotion(\structure\Structure $eStructure): ?array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getMethodOffer(\structure\Structure $eStructure): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getReaders(\structure\Structure $eStructure): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getCharge(): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getSalesFound(\selling\Sale $eSaleMarket, \Collection $ccSale): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function acceptPointing(\structure\Structure $eStructure): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function isPointableAfterPaid(\selling\Sale $eSale): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function pointAfterPaid(\selling\Sale $eSaleMarket): \Collection {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function pointForClosing(\selling\Sale $eSaleMarket, bool $isReachable): ?array {
				return [];
			}

			public static function getClosingIntegration(\structure\Structure $eStructure): string {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function synchronizeBySale(\selling\Sale $eSale): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function synchronizeByMarket(\selling\Sale $eSale): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function synchronizeByMarketDevice(\selling\MarketDevice $eMarketDevice): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getSentAtByMarketDevice(\selling\MarketDevice $eMarketDevice, bool $forUpdate): ?string {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function isSentByMarket(\selling\Sale $eSaleMarket, bool $forUpdate): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function applyToMarket(\selling\Sale $eSaleMarket, \Collection $cMarketDevice): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getCard(\selling\MarketDevice $eMarketDevice, int $checkout): ?array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getCardsFree(\selling\Sale $eSaleMarket, \Collection $cMarketDevice): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getCardsFreeByMarketDevice(\selling\MarketDevice $eMarketDevice): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getCardsUnsettled(\selling\MarketDevice $eMarketDevice, array $checkouts): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getCardsUnpaid(\selling\Sale $eSaleMarket): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function applySaleTaken(\Collection $cMarketDeviceSetAside): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function settleCards(\selling\MarketDevice $eMarketDevice, array $cards, bool $returning): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function lockCards(\selling\MarketDevice $eMarketDevice, array $cards): array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function attachCards(\selling\MarketDevice $eMarketDevice, \selling\Sale $eSale, array $payments, array $cards): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function acceptCardUnrefunded(array $card): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function readSealed(\selling\MarketDevice $eMarketDevice, int $checkout, string $setAsideAt): string {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function lockSubstitutes(\selling\MarketDevice $eMarketDevice, array $checkouts, string $createdAfter, string $createdBefore): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function isMethodReplaceable(\structure\Structure $eStructure): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function switchMethod(\selling\Sale $eSaleMarket, array $payments): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function attachGap(\selling\Sale $eSaleMarket, int $payment): bool {
				return TRUE;
			}

			public static function acceptTransactions(\structure\Structure $eStructure): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getFreeTransactions(\structure\Structure $eStructure, float $amount, string $date): ?array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function lockAccount(\structure\Structure $eStructure): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function checkAmount(float $amount, int $position): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function applyToWallet(\payment\Wallet $eWallet, \Element $eElementCheckout): void {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function createByCustomer(\selling\Customer $eCustomer, float $amount, ?string $description): \Element {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function respondByCustomer(\stdClass $data, \Element $eElementCheckout): never {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function selectCheckout(): array {
				return [];
			}

			public static function hasCheckout(\payment\Payment $ePayment): bool {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

			public static function getRefunded(\payment\Payment $ePayment): ?array {
				throw new \LogicException('Only doAttachGap calls the terminal of the bench');
			}

		}::class;

	}

	/** Un moyen que la caisse propose, autre que celui que pose `getMethod()`. */
	private function getMethodOther(): \payment\Method {

		$eMethod = $this->getMethod();
		$cMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->find(fn(\payment\Method $eMethodMarket) => $eMethodMarket->is($eMethod) === FALSE);

		$this->assertTrue($cMethod->notEmpty(), 'la structure a un second moyen de règlement de caisse');

		return $cMethod->first();

	}

	/** Une vente de marché payée, que son premier ticket a fermée, et dont le ticket se réimprime. */
	private function createMarketSaleClosed(): Sale {

		$eSale = $this->createMarketSaleDelivered();

		$fw = new \FailWatch();

		$this->inStructure($this->eStructure, fn() => MarketLib::closeTicket($eSale));

		$this->assertTrue($fw->ok(), 'ticket du décor refusé : '.json_encode($fw->get()));

		return SaleLib::getById($eSale['id']);

	}

	private function createSaleWithItem(array $properties = []): Sale {

		$eSale = $this->createSale($this->createCustomerIndividual(), $properties);
		$this->under['itemOfSale'] = $this->createItem($eSale)->first()['id'];

		return SaleLib::getById($eSale['id']);

	}

	/**
	 * Un acompte réglé sur une vente confirmée de A, qui la laisse réglée en partie : celui dont la facture d'acompte
	 * se crée (`Payment::acceptDeposit()`, `Sale::acceptGenerateDepositInvoice()`).
	 */
	private function createPaymentDeposit(): \payment\Payment {

		$eSale = $this->createSale($this->createCustomerIndividual(), ['preparationStatus' => Sale::CONFIRMED]);
		$this->createItem($eSale, unitPrice: 10.0);

		$ePayment = new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER),
			'amountIncludingVat' => 4.0,
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		]);

		\payment\PaymentTransactionLib::createForTransaction(SaleLib::getById($eSale['id']), $ePayment);

		return $ePayment;

	}

	private function createCustomerGroupBench(): CustomerGroup {

		$eCustomerGroup = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'Groupe du banc '.uniqid(),
			'type' => CustomerGroup::PRIVATE,
		]);

		// Sans build() : il jugerait le nom et le type saisis, que le banc fixe à des valeurs valides
		CustomerGroupLib::create($eCustomerGroup);

		return $eCustomerGroup;

	}

	private function createGrid(): Grid {

		$eGrid = new Grid([
			'structure' => $this->eStructure,
			'customer' => $this->createCustomerIndividual(),
			'group' => new CustomerGroup(),
			'product' => $this->createProduct('Produit du banc '.uniqid()),
			'price' => 3.5,
			'priceInitial' => NULL,
		]);

		// Sans build() : il jugerait le prix saisi, que le banc fixe à une valeur valide
		GridLib::create($eGrid);

		return $eGrid;

	}

	private function createCampaign(\mail\Attachment $eAttachment = new \mail\Attachment()): Campaign {

		$eCampaign = new Campaign([
			'structure' => $this->eStructure,
			'source' => NULL,
			'sourceGroup' => new CustomerGroup(),
			'sourceShop' => new \shop\Shop(),
			'sourcePeriod' => NULL,
			'to' => ['banc@example.org'],
			'subject' => 'Campagne du banc',
			'content' => '<p>Banc</p>',
			'attachment' => $eAttachment,
			'scheduledAt' => new \DateTimeImmutable(\Clock::datetime())->modify('+2 days')->format('Y-m-d H:i:s'),
		]);

		// Sans build() : il jugerait les destinataires, l'objet et la date saisis, que le banc fixe à des valeurs valides
		CampaignLib::create($eCampaign);

		return $eCampaign;

	}

	/** Une pièce jointe de A, telle que le téléversement la range avant que sa campagne la cite. */
	private function createAttachment(): \mail\Attachment {

		$eAttachment = new \mail\Attachment([
			'structure' => $this->eStructure,
			'upload' => TRUE,
			'name' => 'banc.txt',
			'type' => 'text/plain',
			'content' => 'Pièce du banc',
		]);

		// Sans CampaignLib::createAttachment(), qui n'accepte qu'un fichier reçu par PHP (`is_uploaded_file()`)
		\mail\AttachmentLib::create($eAttachment);

		return $eAttachment;

	}

	/**
	 * Une vente ou une facture réglée 2,70 € de plus que son prix, sans règlement : la route du choix du trop-perçu ne
	 * lit que le statut et le montant réglé, et un règlement en ferait écrire la pièce par `PaymentLib`.
	 */
	private function createOverpaid(Sale|Invoice $e): Sale|Invoice {

		$e = ($e instanceof Sale) ? SaleLib::getById($e['id']) : InvoiceLib::getById($e['id']);
		$price = ($e instanceof Sale) ? $e['priceIncludingVat'] : $e['netPriceIncludingVat'];

		// Sans Lib : `paymentAmount` et `paymentStatus` se recalculent des règlements, que le décor ne monte pas
		$e::model()->update($e, ['paymentStatus' => Sale::OVERPAID, 'paymentAmount' => ($price ?? 0.0) + 2.70]);

		return $e;

	}

	/**
	 * Une facture sur une vente livrée, arrêtée à `create()` comme dans `CreditNoteInvoiceHistory` :
	 * `InvoiceLib::generate()` fabrique le PDF et valide sa propre transaction.
	 */
	private function createInvoice(string $status, ?string $paymentStatus = NULL): Invoice {

		$eSale = $this->createSaleWithItem();

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => ($status === Invoice::GENERATED) ? Invoice::CONFIRMED : $status,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'date' => $eSale['deliveredAt'],
		]);

		InvoiceLib::create($eInvoice);

		// Sans InvoiceLib::generate(), dont le rendu demande le moteur de PDF et valide sa propre transaction : la
		// facture émise ne diffère, pour les contrôles des routes, que par son statut
		if($status === Invoice::GENERATED) {
			Invoice::model()->update($eInvoice, ['status' => Invoice::GENERATED]);
		}

		// Le règlement en attente qu'un encaissement demande, posé comme l'émission le poserait
		if($paymentStatus !== NULL) {
			Invoice::model()->update($eInvoice, ['paymentStatus' => $paymentStatus]);
		}

		return InvoiceLib::getById($eInvoice['id']);

	}

	private function createOrderForm(): Pdf {

		$eSale = $this->createSaleWithItem();

		// Sans PdfLib, qui le générerait depuis la vente par le moteur de rendu : la route ne lit que la ligne
		$ePdf = new Pdf([
			'type' => Pdf::ORDER_FORM,
			'sale' => $eSale,
			'name' => 'BC-BANC-'.uniqid(),
			'crc32' => $eSale['crc32'],
			'structure' => $eSale['structure'],
			'content' => new PdfContent(),
			'version' => 1,
			'emailedAt' => NULL,
			'createdAt' => Pdf::model()->now(),
		]);

		Pdf::model()->insert($ePdf);

		return $ePdf;

	}

	/**
	 * Un poste resté ouvert sur un marché que l'on a clôturé : la clôture date le constat sur le poste
	 * (`MarketDevice.closedAt`), et le poste attend d'être déclaré perdu.
	 */
	private function createMarketDeviceClosed(): MarketDevice {

		$eMarketDevice = $this->takeService($this->createMarket(['preparationStatus' => Sale::SELLING]), 'banc'.uniqid());

		// Sans la clôture du marché, qui ferait aussi ses ventes et sa caisse : seul le constat sur le poste compte ici
		MarketDevice::model()->update($eMarketDevice, ['closedAt' => \Clock::datetime()]);

		return $eMarketDevice;

	}

	private function createSetAside(string $reason): MarketDeviceSetAside {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$content = json_encode(['sale' => [], 'items' => [], 'payments' => []]);

		// Insertion directe : une vente qu'un poste rendu n'a pas pu ajouter au marché, telle que l'envoi la range
		// (`MarketDeviceLib`), sans rejouer l'envoi scellé qui la produit ; les routes ne lisent que son état
		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'marketDevice' => new MarketDevice(),
			'sequence' => NULL,
			'reason' => $reason,
			'key' => NULL,
			'content' => json_decode($content, TRUE),
			'sha256' => hash('sha256', $content.uniqid()),
			'user' => $this->eUserWitness,
			'status' => MarketDeviceSetAside::WAITING,
		]);

		MarketDeviceSetAside::model()->insert($eMarketDeviceSetAside);

		return $eMarketDeviceSetAside;

	}

}
?>
