<?php
namespace dev;

/**
 * Le tour des routes d'écriture de l'API, depuis la spécification que le générateur publie
 * (\dev\ApiDocLib::buildOpenApiSpec()), pour qu'une route neuve ne retombe pas dans un défaut déjà
 * relevé sur une autre. Les défauts relevés par un intégrateur sur le bac à sable le 25/11 :
 *
 * - `500` : une route d'écriture répond une erreur interne. Chaque propriété d'un PUT est envoyée seule
 *   (avec son groupe quand la ressource en déclare un), d'abord avec la valeur que GET relit, puis avec
 *   chaque valeur d'un autre type que celui documenté, jusque dans les parts d'une liste et les champs
 *   d'un objet. Le corps complet relu est renvoyé. Chaque POST et chaque PATCH reçoit son corps
 *   d'exemple, puis ce corps avec chacune de ces valeurs.
 * - `accepté` : une valeur d'un autre type est acceptée, et la route écrit ce qu'elle en a déduit.
 * - `sans-champ` : une valeur d'un autre type est refusée sans que le refus nomme le champ, ou par un
 *   autre statut que 400, ou que le 404 `unknown_<champ>` d'une référence.
 * - `champ` : l'exemple documenté d'un POST est refusé par un `missing_*`, un champ que la route lit
 *   dans le corps sans que la documentation le publie.
 * - `exemple` : le corps d'exemple documenté est refusé par une étape de construction, hors doublon.
 *   Une référence d'exemple est remplacée par un élément de la structure : une référence à un élément
 *   qui n'existe pas est un refus légitime, pas un défaut.
 * - `non-publié` : une création garde un champ que l'élément relit sans que son corps le publie.
 *   Chaque champ relu absent du corps est envoyé avec l'exemple, puis avec l'exemple dont un champ à
 *   valeurs fixées prend chacune de ses autres valeurs, un champ pouvant n'être lu que sous l'une
 *   d'elles : la durée de vie d'une série n'est lue que pour une série pérenne. Relevé sur POST series
 *   le 26/11, où `perennialLifetime` n'était publié qu'en modification.
 * - `forme` : un PUT à modification partielle ne refuse pas sous son code `properties` en chaîne
 *   (`properties_not_list`), un champ relu que la route n'écrit pas envoyé seul (`property_not_allowed`),
 *   ou une clé que la ressource ne connaît pas (`property_unknown`) ; ou il refuse comme inconnu ce champ
 *   relu renvoyé avec le corps complet, qu'il doit ignorer. Relevé par les glaçons de l'API le 26/11, où
 *   `properties` en chaîne rendait 500.
 * - `non-écrit` : un PUT accepte une propriété avec une autre valeur que celle relue, et la relit autrement
 *   qu'il l'a reçue. Chaque propriété acceptée avec sa valeur relue est renvoyée seule avec une autre
 *   valeur de son type (getOtherValue()). Relevé par un intégrateur le 05/12, où PUT plot/{id} répondait
 *   200 sans écrire la surface.
 * - `ignoré` : un PUT accepte, dans le corps complet relu, un champ qu'il n'écrit pas envoyé avec une
 *   autre valeur que celle relue, ou un POST accepte un champ que la lecture rend et que le corps publié
 *   de la création ne porte pas. Le socle les refuse depuis le 05/12 (`property_not_written`) : une
 *   valeur ignorée derrière un 2xx laissait le client croire qu'elle était écrite.
 * - `hors-règle` : une création dont la référence dit que les champs dépendent de l'élément envoyé, et que
 *   le tour n'éprouve donc pas en lecture seule, sans être nommée dans CREATION_READ_ONLY_OUTSIDE.
 *
 * Deux défauts voisins sortent aussi : un message de l'écran qui suppose une page (« Rechargez la
 * page »), sous `écran`, et un avertissement PHP levé par une écriture qui répond pourtant, sous
 * `avertissement`. La forme non documentée d'un champ et les refus en anglais se lisent dans les
 * sources, et sont l'inventaire de ApiDocWriteSentinelTest.
 *
 * Chaque défaut encore connu est dans KNOWN, avec sa route : le test est rouge sur un défaut qui n'y
 * est pas, et sur une entrée de KNOWN que le tour ne voit plus, pour que la liste ne fasse que baisser.
 *
 * Le tour se joue sur la structure de décor F1 (ApiTest::STRUCTURE). Un élément que sa liste ne rend
 * pas y est créé par l'exemple de sa création, ses références créées de même, sous une référence
 * provisoire (SEED) : chaque appel est annulé aussitôt, et ce qu'il vise est recréé avant lui. Les
 * RH, que le décor n'a pas, sont rouvertes avant chaque appel.
 *
 * Chaque écriture publiée est jouée, ou nommée avec sa raison dans EXTERNAL (elle sort du serveur ou
 * de la base) ou dans UNREACHED (le tour ne sait pas créer l'élément qu'elle vise) : le test est rouge
 * sur une route ni jouée ni nommée, et sur une route nommée que le tour joue. Un module en
 * `DOCUMENTED = FALSE` n'est pas publié, donc pas joué : le tour part de ce que lit un intégrateur.
 *
 * Lancement : dev/test package=dev file=ApiWriteTour
 */
class ApiWriteTourTest extends ApiTest {

	/**
	 * Les écritures que le tour ne joue pas, parce qu'elles sortent du serveur ou de la base, que la
	 * transaction du test n'annule pas.
	 */
	const EXTERNAL = [
		'POST webhook' => "La création envoie un défi à l'adresse de l'abonnement.",
		'PATCH webhook/{id}/enable' => "La réactivation envoie un défi à l'adresse de l'abonnement.",
		'PATCH webhook/{id}/test' => "L'essai envoie une livraison à l'adresse de l'abonnement.",
		'PATCH webhook/{id}/verify' => "La vérification envoie une livraison à l'adresse de l'abonnement.",
		'PATCH webhookDelivery/{id}/resend' => "Le renvoi envoie la livraison à l'adresse de l'abonnement.",
		'PATCH invoice/{id}/send' => "Envoie la facture par e-mail au client.",
		'PATCH invoice/{id}/remind' => "Envoie une relance par e-mail au client.",
		'PATCH sale/{id}/sendDeliveryNote' => "Envoie le bon de livraison par e-mail au client.",
		'PATCH sale/{id}/sendOrderForm' => "Envoie le devis par e-mail au client.",
		'PATCH marketSale/{id}/ticket' => "Envoie le ticket de caisse par e-mail à l'adresse donnée.",
		'POST invite' => "Envoie l'invitation par e-mail.",
		'POST block/image' => "Écrit l'image dans le stockage des médias.",
		'PUT block/{id}/media' => "Écrit le média dans le stockage des médias.",
		'PUT plant/{id}/vignette' => "Écrit la vignette dans le stockage des médias.",
		'PUT product/{id}/vignette' => "Écrit la vignette dans le stockage des médias.",
		'PUT tool/{id}/vignette' => "Écrit la vignette dans le stockage des médias.",
		'POST proof/{id}/file' => "Écrit la page du justificatif dans le stockage des médias.",
	];

	/**
	 * Les écritures que le tour ne peut pas jouer sur le décor : l'élément qu'elles visent n'est rendu
	 * par aucune liste, ni par la liste d'un autre élément, et sa création est refusée ou n'est pas
	 * publiée. Chaque raison reprend mot pour mot la cause que le tour donne quand la route sort de
	 * cette liste, et chaque refus d'une création qu'elle cite est relevé dans KNOWN ou dans
	 * DATA_REFUSALS.
	 */
	const UNREACHED = [
		'PATCH webhook/{id}/rotate' => "GET webhookList ne rend rien, et aucune création ne rend Webhook.",
		'PATCH webhook/{id}/pause' => "GET webhookList ne rend rien, et aucune création ne rend Webhook.",
		'PATCH webhook/{id}/resume' => "GET webhookList ne rend rien, et aucune création ne rend Webhook.",
		'PUT asset/{id}' => "GET assetList ne rend rien, et l'exemple de POST asset est refusé (Asset::accountNumber.asset, Asset::accountLabel.class, Asset::resumeDate.inconsistent, Asset::economicAmortization.inconsistent).",
		'PUT bankAccount/{id}' => "GET bankAccountList ne rend rien, et l'exemple de POST bankAccount est refusé (BankAccount::accountNumber.checkIsBank).",
		'PUT cash/{id}' => "GET cashList ne rend rien, et aucune création ne rend Cash.",
		'PUT register/{id}' => "GET registerList ne rend rien, et l'exemple de POST register est refusé (Register::paymentMethod.check).",
		'PUT absence/{id}' => "GET absenceList ne rend rien, et l'exemple de POST absence est refusé (Absence::to.consistency).",
		'PUT block/{id}' => "GET lesson/{id}/blocksList n'a aucun Lesson à lire, et l'exemple de POST block est refusé (scope_not_open).",
		'PUT chapter/{id}' => "GET course/{id}/chapterList n'a aucun Course à lire, et l'exemple de POST chapter est refusé (scope_not_open).",
		'PUT chapter/{id}/lessonsOrder' => "GET course/{id}/chapterList n'a aucun Course à lire, et l'exemple de POST chapter est refusé (scope_not_open).",
		'PUT course/{id}' => "GET courseList ne rend rien, et l'exemple de POST course est refusé (scope_not_open).",
		'PUT course/{id}/chaptersOrder' => "GET courseList ne rend rien, et l'exemple de POST course est refusé (scope_not_open).",
		'PUT course/{id}/objectiveList' => "GET courseList ne rend rien, et l'exemple de POST course est refusé (scope_not_open).",
		'PUT faq/{id}' => "GET faqList ne rend rien, et l'exemple de POST faq est refusé (scope_not_open).",
		'PUT lesson/{id}' => "GET chapter/{id}/lessonList n'a aucun Chapter à lire, et l'exemple de POST lesson est refusé (scope_not_open).",
		'PUT lesson/{id}/blocksOrder' => "GET chapter/{id}/lessonList n'a aucun Chapter à lire, et l'exemple de POST lesson est refusé (scope_not_open).",
		'PUT lesson/{id}/questionsOrder' => "GET chapter/{id}/lessonList n'a aucun Chapter à lire, et l'exemple de POST lesson est refusé (scope_not_open).",
		'PUT phase/{id}' => "GET course/{id}/phasesList n'a aucun Course à lire, et l'exemple de POST phase est refusé (scope_not_open).",
		'PUT question/{id}' => "GET lesson/{id}/questionsList n'a aucun Lesson à lire, et l'exemple de POST question est refusé (scope_not_open).",
		'PUT reminder/{id}' => "GET reminderList ne rend rien, et l'exemple de POST reminder est refusé (Reminder::week.notPast).",
		'PATCH reminder/{id}/check' => "GET reminderList ne rend rien, et l'exemple de POST reminder est refusé (Reminder::week.notPast).",
		'PATCH reminder/{id}/uncheck' => "GET reminderList ne rend rien, et l'exemple de POST reminder est refusé (Reminder::week.notPast).",
		'PUT forecast/{id}' => "GET forecastList ne rend rien, et l'exemple de POST forecast est refusé (Forecast::season.check, Forecast::proPart.consistency).",
		'PUT productCategory/{id}' => "GET productCategoryList ne rend rien, et l'exemple de POST productCategory est refusé (Category::icon.check).",
		'PUT catalogOffer/{id}' => "GET catalogOfferList ne rend rien, et l'exemple de POST catalogOffer est refusé (Offer::product.offerable).",
		'PUT compositionItem/{id}' => "GET composition/{id}/itemsList n'a aucun Composition à lire, et l'exemple de POST compositionItem est refusé (missing_composition).",
		'PUT composition/{id}' => "GET compositionList ne rend rien, et l'exemple de POST composition est refusé (unknown_product).",
		'PATCH composition/{id}/addProducts' => "GET compositionList ne rend rien, et l'exemple de POST composition est refusé (unknown_product).",
		'PUT invoice/{id}' => "GET invoiceList ne rend rien, et l'exemple de POST invoice est refusé (accept_invoice).",
		'PATCH invoice/{id}/confirm' => "GET invoiceList ne rend rien, et l'exemple de POST invoice est refusé (accept_invoice).",
		'PATCH invoice/{id}/cancel' => "GET invoiceList ne rend rien, et l'exemple de POST invoice est refusé (accept_invoice).",
		'PATCH invoice/{id}/regenerate' => "GET invoiceList ne rend rien, et l'exemple de POST invoice est refusé (accept_invoice).",
		'PATCH invoice/{id}/payments' => "GET invoiceList ne rend rien, et l'exemple de POST invoice est refusé (accept_invoice).",
		'PATCH invoice/{id}/neverPaid' => "GET invoiceList ne rend rien, et l'exemple de POST invoice est refusé (accept_invoice).",
		'PATCH marketDevice/{id}/return' => "Aucune liste ne rend MarketDevice, et l'exemple de POST marketDevice est refusé (unknown_market).",
		'PATCH marketDevice/{id}/replacePayment' => "Aucune liste ne rend MarketDevice, et l'exemple de POST marketDevice est refusé (unknown_market).",
		'PATCH marketDevice/{id}/lost' => "Aucune liste ne rend MarketDevice, et l'exemple de POST marketDevice est refusé (unknown_market).",
		'POST marketSaleUnsealed/{id}/manual' => "Aucune liste ne rend MarketSaleUnsealed, et l'exemple de POST marketSaleUnsealed est refusé (unknown_market).",
		'PUT shopDate/{id}' => "GET shopDateList ne rend rien, et l'exemple de POST shopDate est refusé (missing_shop).",
		'PUT shopDepartment/{id}' => "GET shop/{id}/departmentsList n'a aucun Shop à lire, et l'exemple de POST shopDepartment est refusé (unknown_shop).",
		'PUT point/{id}' => "GET pointList ne rend rien, et l'exemple de POST point est refusé (invalid_type).",
		'PUT shopRange/{id}' => "GET shop/{id}/rangesList n'a aucun Shop à lire, et l'exemple de POST shopRange est refusé (unknown_shop).",
		'PUT shopShare/{id}' => "GET shop/{id}/sharesList n'a aucun Shop à lire, et aucune création ne rend Share.",
		'PUT shop/{id}' => "GET shopList ne rend rien, et aucune création ne rend Shop.",
		'PUT production/{id}' => "GET productionList ne rend rien, et l'exemple de POST production est refusé (Production::fqn.check, Production::startedAt.check).",
		'PUT equipmentReading/{id}' => "GET equipmentReadingList ne rend rien, et l'exemple de POST equipmentReading est refusé (EquipmentReading::equipment.owned).",
		'PUT equipment/{id}' => "GET equipmentList ne rend rien, et l'exemple de POST equipment est refusé (Equipment::tool.check).",
		'PUT maintenanceDone/{id}' => "GET maintenanceDoneList ne rend rien, et l'exemple de POST maintenanceDone est refusé (MaintenanceDone::equipment.owned).",
		'PUT maintenance/{id}' => "GET maintenanceList ne rend rien, et l'exemple de POST maintenance est refusé (Maintenance::equipment.owned).",
		'PUT waterMeter/{id}' => "GET waterMeterList ne rend rien, et l'exemple de POST waterMeter est refusé (WaterMeter::digits.check).",
		'PUT waterReading/{id}' => "GET waterReadingList ne rend rien, et l'exemple de POST waterReading est refusé (WaterReading::meter.owned).",
		'PUT tool/{id}' => "GET toolList ne rend rien, et l'exemple de POST tool est refusé (500).",
	];

	/**
	 * Les refus d'un exemple qui tiennent au décor, à un scope que la clé du test ne peut pas ouvrir, ou
	 * à l'élément que le tour vise, le premier de sa liste, et non à la documentation : ils ne sont pas
	 * relevés. Une entrée que le tour ne voit plus fait rougir le test.
	 */
	const DATA_REFUSALS = [
		'exemple POST financialYear max_financial_year_open' => "Le décor a déjà deux exercices ouverts, le plus qu'une structure peut en tenir.",
		'exemple POST presence Presence::to.present' => "Le membre de l'équipe du décor, le premier de teammateList, est présent depuis le 1er janvier 2025 sans date de départ.",
		'exemple POST course scope_not_open' => "Le scope learning.course:write n'est pas encore ouvert : le serveur refuse avant de lire le corps (framework/core/Api.php, validateScope()).",
		'exemple POST chapter scope_not_open' => "Même scope, pas encore ouvert.",
		'exemple POST phase scope_not_open' => "Même scope, pas encore ouvert.",
		'exemple POST lesson scope_not_open' => "Même scope, pas encore ouvert.",
		'exemple POST block scope_not_open' => "Même scope, pas encore ouvert.",
		// Hors de la règle des champs en lecture seule : la route s'écrit elle-même (requestPost()), et la
		// référence publie ses champs comme dépendant de l'élément envoyé
		'exemple POST question scope_not_open' => "Même scope, pas encore ouvert.",
		'exemple POST faq scope_not_open' => "Même scope, pas encore ouvert.",
		'exemple POST customerPrice Grid::product.sellable' => "Le premier produit de productList du décor est les frais de livraison, qui ne se vendent pas.",
		'exemple POST catalogOffer Offer::product.offerable' => "Le premier produit de productList du décor est les frais de livraison, qu'aucun catalogue ne propose.",
		'exemple PATCH product/{id}/stock Product::stock.inactive' => "Le premier produit de productList du décor est les frais de livraison, dont le stock n'est pas suivi.",
		'exemple PATCH product/{id}/disableStock accept_disablestock' => "Même produit, dont le stock n'est pas suivi.",
		'exemple POST composition unknown_product' => "Le décor n'a aucun produit composé : le produit que le tour ajoute à l'exemple, le premier de productList, est les frais de livraison.",
		'exemple POST invoice accept_invoice' => "Le premier client de customerList du décor est collectif, et un client collectif n'est pas facturé. Le deuxième est individuel.",
		'exemple PATCH sale/{id}/deliveryNote Structure::disabled' => "Les bons de livraison sont fermés sur le décor.",
		'exemple PATCH sale/{id}/orderForm Structure::disabled' => "Les devis sont fermés sur le décor.",
		'exemple PATCH sale/{id}/confirm accept_status' => "La première vente de saleList du décor est déjà confirmée, livrée ou annulée.",
		'exemple PATCH market/{id}/confirm accept_status_confirmed' => "Les six marchés du décor sont en vente, un statut d'où aucun de ces trois gestes ne part.",
		'exemple PATCH market/{id}/draft accept_status_draft' => "Même cause, les marchés du décor sont en vente.",
		'exemple PATCH market/{id}/open accept_status_selling' => "Même cause, les marchés du décor sont déjà en vente.",
		'exemple PATCH marketSale/{id}/payment accept_market_sale_update' => "La première vente du premier marché du décor est livrée, et une vente livrée ne se modifie plus.",
		'exemple PATCH marketSale/{id}/discount accept_market_discount' => "Même vente, livrée.",
		'exemple PATCH marketSale/{id}/round sale_not_open' => "Même vente, livrée.",
		'exemple PATCH marketSale/{id}/pay accept_market_sale_update' => "Même vente, livrée.",
		'exemple PATCH marketSale/{id}/dissociate accept_market_sale_update' => "Même vente, livrée.",
		'exemple PATCH series/{id}/bedSize Place::bedsCheck' => "La série que le tour crée par l'exemple de POST series, le décor n'en ayant aucune, n'occupe aucune planche.",
		'exemple PATCH series/{id}/open accept_open' => "La série que le tour crée par l'exemple de POST series est ouverte, et seule une série clôturée se rouvre.",
		'exemple PATCH task/{id}/harvest Task::harvest.notHarvest' => "L'intervention que le tour crée par l'exemple de POST task, le décor n'en ayant aucune, n'est pas une récolte.",
		'exemple PATCH task/{id}/todo Task::status.todo' => "L'intervention que le tour crée par l'exemple de POST task est à faire, et seule une intervention faite peut être remise à faire.",
		'exemple POST task/plannedIncrement Task::tasks.postpone' => "L'intervention que le tour crée par l'exemple de POST task n'a pas de semaine prévue, l'exemple laissant planned à null, et seule une intervention prévue se décale.",
		'exemple POST task/plannedUsers Task::plannedUsers.absent' => "Même intervention, sans semaine prévue, et la route n'affecte personne à une intervention sans semaine prévue (\\planning\\TaskBatchLib::getUser()).",
		'exemple POST equipmentReading EquipmentReading::equipment.owned' => "Le décor n'a aucun équipement, et l'exemple de POST equipment est refusé (KNOWN) : la référence reste celle de l'exemple.",
		'exemple POST maintenance Maintenance::equipment.owned' => "Même cause que pour un relevé d'équipement.",
		'exemple POST maintenanceDone MaintenanceDone::equipment.owned' => "Même cause que pour un relevé d'équipement.",
		'exemple POST waterReading WaterReading::meter.owned' => "Le décor n'a aucun compteur d'eau, et l'exemple de POST waterMeter est refusé (KNOWN) : la référence reste celle de l'exemple.",
		'exemple PATCH series/{id}/continue Series::perennialStatus.continue' => "La série que le tour crée par l'exemple de POST series est annuelle, et seule une pérenne en culture se continue.",
		'exemple PATCH series/{id}/finish Series::perennialStatus.finish' => "La série que le tour crée par l'exemple de POST series est annuelle, et seule une pérenne en culture s'arrête.",
	];

	/**
	 * Les défauts connus le 25/11, découpés en lots par le chef de projet, et ceux que le tour a vus le
	 * 26/11 en passant sur le décor : `typologie route détail`.
	 */
	const KNOWN = [
		// 500 sur une propriété seule ou une valeur d'un autre type
		'500 PUT action/{id} pace',
		'500 POST tool',
		'500 POST absence from',
		'500 PATCH sale/{id}/payments payments',
		'500 PATCH sale/{id}/payments payments[].id',
		// Le refus de `PaymentTransactionLib::prepare()` par `$fw->validate()` sortait en 500, il sort en
		// 400 depuis le lot 7 de la passe G1 de l'API, sous un code `Payment::*` qui ne nomme pas `payments` :
		// au lot 8
		'sans-champ PATCH sale/{id}/payments payments[]',
		'sans-champ PATCH sale/{id}/payments payments[].id',
		'sans-champ PATCH sale/{id}/payments payments[].status',
		'sans-champ PATCH sale/{id}/payments payments[].paidAt',
		'sans-champ PATCH sale/{id}/payments payments[].transaction',
		'500 PATCH market/{id}/prices prices[].item',
		// Avertissement PHP sur une écriture qui répond
		'avertissement POST catalogOffer',
		'avertissement PUT plantVariety/{id} stock',
		'avertissement PATCH market/{id}/prices prices',
		'avertissement POST forecast privatePart',
		'avertissement POST customerPrice price',
		// Un champ editor relu par GET garde sa racine `<main>`, que `XmlLib::fromHtml()` enveloppe une
		// seconde fois, et la réparation lève la notice « Repair invalid XML »
		'avertissement PUT sequence/{id} description',
		'avertissement PUT sequence/{id} (corps relu)',
		'avertissement PUT note/{id} content',
		'avertissement PUT note/{id} (corps relu)',
		'avertissement PUT plantSize/{id} comment',
		'avertissement PUT plantSize/{id} (corps relu)',
		// Champ exigé par la route sans être publié
		'champ POST proof missing_content',
		'champ POST compositionItem missing_composition',
		'champ POST composition missing_product',
		'champ POST invoice missing_customer',
		'champ POST invoice/deposit missing_payment',
		'champ POST saleItem missing_sale',
		'champ POST marketSaleItem missing_sale',
		'champ POST timesheet/distribution missing_tasks',
		'champ POST shopDate missing_shop',
		'champ PATCH market/{id}/prices missing_prices',
		// Exemple de la documentation refusé
		'exemple POST register Register::paymentMethod.check',
		'exemple POST journalCode JournalCode::code.check',
		'exemple POST forecast Forecast::season.check',
		'exemple POST productCategory Category::icon.check',
		'exemple POST product Product::vat.input',
		'exemple POST market Sale::source.check',
		'exemple POST production Production::fqn.check',
		'exemple POST production Production::startedAt.check',
		'exemple POST waterMeter WaterMeter::digits.check',
		'exemple POST account Account::class.numeric',
		'exemple POST account Account::vatClass.prefix',
		'exemple POST asset Asset::accountNumber.asset',
		'exemple POST asset Asset::accountLabel.class',
		'exemple POST asset Asset::resumeDate.inconsistent',
		'exemple POST asset Asset::economicAmortization.inconsistent',
		'exemple POST bankAccount BankAccount::accountNumber.checkIsBank',
		'exemple POST absence Absence::to.consistency',
		'exemple POST pattern Pattern::privateAccountNumber.notExists',
		'exemple POST pattern Pattern::linesEmpty',
		'exemple POST zone Zone::seasonFirst.structure',
		'exemple POST forecast Forecast::proPart.consistency',
		// Le décor n'a aucune boutique à lire : l'exemple garde l'identifiant publié, qui n'en désigne aucune de la structure
		'exemple POST shopDepartment unknown_shop',
		'exemple POST shopRange unknown_shop',
		'exemple POST customerPrice Grid::priceInitial.value',
		'exemple POST sale Sale::preparationStatus.transition',
		'exemple PATCH sale/{id}/customer Sale::customer.required',
		'exemple POST reminder Reminder::week.notPast',
		'exemple POST action Action::categories.known',
		'exemple POST market Sale::preparationStatus.transition',
		'exemple PATCH sale/{id}/addProducts Item::createEmpty',
		'exemple POST equipment Equipment::tool.check',
		// La route lit `type`, que la documentation ne publie pas
		'exemple POST point invalid_type',
		// `market` n'est publié ni comme la référence d'un élément ni avec un exemple
		'exemple POST marketDevice unknown_market',
		// Hors de la règle des champs en lecture seule : la ressource étend Api et non ModuleApi, et n'a donc
		// pas validateCreateReadOnly()
		'exemple POST marketSaleUnsealed unknown_market',
		'exemple POST marketSale unknown_market',
		'exemple POST marketSale/notPaid unknown_market',
		// Message de l'écran, qui suppose une page à recharger
		'écran PUT seriesCultivation/{id} Cultivation::varietiesUnit.check',
		'écran POST seriesCultivation Cultivation::varietiesUnit.check',
		'écran POST series Cultivation::varietiesUnit.check',
		// Valeur d'un autre type acceptée : des coordonnées qui ne sont pas un tracé, une liste de tiers qui
		// n'en est pas une
		'accepté POST plot coordinates',
		'accepté PUT zone/{id} coordinates',
		'accepté PUT system placeLngLat',
		'accepté PUT pattern/{id} thirdPartiesList',
		'accepté PUT pattern/{id} thirdPartiesList[]',
		// Valeur acceptée puis relue autrement, relevé le 2026-12-05 et à corriger route par route : la route
		// la recalcule depuis un autre champ (densité, semences, semaines d'un itinéraire, largeurs de la
		// série, saison d'un traitement), ou ne l'écrit que pour une variante de l'élément
		'non-écrit PUT customer/{id} firstName',
		'non-écrit PUT customer/{id} lastName',
		'non-écrit PUT customer/{id} commercialName',
		'non-écrit PUT saleItem/{id} price',
		'non-écrit PUT sequenceCrop/{id} density',
		'non-écrit PUT sequenceCrop/{id} seedlingSeeds',
		'non-écrit PUT sequenceFlow/{id} weekStart',
		'non-écrit PUT sequenceFlow/{id} weekStop',
		'non-écrit PUT sequenceFlow/{id} yearStart',
		'non-écrit PUT sequenceFlow/{id} yearStop',
		'non-écrit PUT sequenceFlow/{id} seasonOnly',
		'non-écrit PUT sequenceFlow/{id} seasonStart',
		'non-écrit PUT sequenceFlow/{id} seasonStop',
		'non-écrit PUT sequenceFlow/{id} frequency',
		'non-écrit PUT sequence/{id} perennialLifetime',
		'non-écrit PUT seriesCultivation/{id} density',
		'non-écrit PUT seriesCultivation/{id} varietiesUnit',
		'non-écrit PUT seriesCultivation/{id} seedlingSeeds',
		'non-écrit PUT series/{id} bedWidth',
		'non-écrit PUT series/{id} alleyWidth',
		'non-écrit PUT task/{id} treatmentStart',
		'non-écrit PUT task/{id} treatmentStop',
		'non-écrit PUT task/{id} treatmentReentry',
		'non-écrit PUT task/{id} treatmentBbch',
		'non-écrit PUT system placeLngLat',
		'non-écrit PUT action/{id} soil',
	];

	/**
	 * Les valeurs d'un autre type acceptées sur un champ que la documentation dit ignoré, et qui n'est
	 * donc pas lu : ce ne sont pas des défauts. Les champs d'une culture que la création d'une série ne
	 * construit pas (« Ses autres champs sont ignorés », `production/series/ui/Dev.o.php`, Series.cultivations),
	 * `done` pour une intervention à faire, que la création ne construit que pour une intervention
	 * faite, et les espèces `plants` d'une série, ignorées avec `cultivations`. Une entrée que le tour
	 * ne voit plus fait rougir le test.
	 */
	const IGNORED = [
		'accepté POST series cultivations[].series' => "Champ de la culture rendu en lecture, la série est celle qui est créée.",
		'accepté POST series cultivations[].season' => "Champ de la culture rendu en lecture, la saison est celle de la série.",
		'accepté POST series cultivations[].area' => "Champ de la culture rendu en lecture, calculé depuis l'assolement.",
		'accepté POST series cultivations[].areaPermanent' => "Champ de la culture rendu en lecture, calculé depuis l'assolement.",
		'accepté POST series cultivations[].length' => "Champ de la culture rendu en lecture, calculé depuis l'assolement.",
		'accepté POST series cultivations[].lengthPermanent' => "Champ de la culture rendu en lecture, calculé depuis l'assolement.",
		'accepté POST series cultivations[].harvestedByUnit' => "Champ de la culture rendu en lecture, calculé depuis les récoltes.",
		'accepté POST series cultivations[].unitWeight' => "Champ de la culture que la création ne construit pas.",
		'accepté POST series cultivations[].bunchWeight' => "Champ de la culture que la création ne construit pas.",
		'accepté POST series cultivations[].harvestMonths' => "Champ de la culture rendu en lecture, calculé depuis les récoltes.",
		'accepté POST series cultivations[].harvestWeeks' => "Champ de la culture rendu en lecture, calculé depuis les récoltes.",
		'accepté POST series plants' => "Ignorée avec cultivations, que porte l'exemple (Series.plants) : la route ne compose depuis plants qu'une série sans cultivations.",
		'accepté POST series plants[]' => "Même cause que plants.",
		'accepté POST task done' => "L'exemple crée une intervention à faire, dont done n'est pas construit.",
		'accepté POST task done.date' => "Même cause que done.",
		'accepté POST task done.week' => "Même cause que done.",
	];

	/**
	 * Les créations hors de la règle des champs en lecture seule (`checkCreationReadOnly()`), chacune avec sa
	 * raison. Une création que le tour écarte sans y figurer se relève (`hors-règle`), une entrée qu'il n'écarte
	 * plus fait rougir le test. POST question et POST marketSaleUnsealed sont aussi hors de la règle, mais le tour
	 * ne les crée pas : elles sont nommées sur leur exemple refusé, dans DATA_REFUSALS et dans KNOWN.
	 */
	const CREATION_READ_ONLY_OUTSIDE = [
		'POST task' => "La liste de création de series\\Task est une closure, qui dépend de la catégorie envoyée (TaskLib::getPropertiesCreate()), et la référence publie ses champs comme dépendant de l'élément envoyé.",
	];

	/** La première référence provisoire, que les suivantes décrémentent : aucun champ ne la porte. */
	const SEED = -900000000;

	/** Chaque défaut relevé, avec les exceptions d'un 500, vides pour un autre défaut. */
	private array $observed = [];

	private array $refused = [];
	private array $ignored = [];
	private array $outside = [];
	private array $covered = [];
	private array $unreached = [];

	private array $spec = [];
	private array $lists = [];

	/** Les éléments que le tour crée : référence provisoire => [schéma, route de création, corps]. */
	private array $seeds = [];

	/** Ceux que l'appel en cours a recréés : référence provisoire => identifiant. */
	private array $created = [];

	/** Le premier élément de chaque schéma, ou la raison pour laquelle il n'y en a pas, le temps du tour. */
	private array $firsts = [];

	protected function getTransactionModel(): \ModuleModel {
		return new \series\TaskModel();
	}

	private function getSpec(): array {

		$libModule = new \dev\ModuleLib();
		$libModule->load();

		return \dev\ApiDocLib::buildOpenApiSpec(\dev\ApiDocLib::getDocumentedModules(), $libModule);

	}

	/** Un schéma sans contrainte s'écrit `{}`, un objet vide que PHP rend en stdClass. */
	private function resolve(mixed $schema): array {

		if(is_array($schema) === FALSE) {
			return [];
		}

		if(isset($schema['$ref'])) {
			return $this->spec['components']['schemas'][substr($schema['$ref'], strlen('#/components/schemas/'))] ?? [];
		}

		return $schema;

	}

	/**
	 * L'appel d'une route, annulé aussitôt : chaque écriture part de la structure telle que la base la
	 * porte, et non de ce qu'une écriture précédente y a laissé (un pluviomètre déplacé par une valeur
	 * d'un autre type faisait refuser l'exemple d'un autre). La transaction de la méthode est rouverte
	 * même quand la route l'a fermée par un commit ou un rollback, sans quoi les suivantes joueraient
	 * hors de toute transaction.
	 */
	private function call(string $method, string $route, array $body = [], array $get = []): array {

		$this->created = [];

		// Le décor n'a pas les RH, que les absences et les contrats demandent. Elles s'ouvrent dans les réglages que le
		// processus garde, jamais en base : la ligne écrite resterait verrouillée jusqu'à l'annulation de l'appel, et
		// croiserait la chaîne de signatures que tient un autre test de la structure, d'où un interblocage. Une écriture
		// de la route oublie ces réglages (`FeatureLib::forget()`), chaque appel les rouvre donc ; l'exécuteur les oublie
		// avant chaque méthode de test (`main/Lime.s.php`), aucun autre fichier ne les trouve ouverts
		$this->eStructure->conf(\structure\Feature::class)['hasHr'] = TRUE;

		try {

			$get = $this->replaceSeeds($get);
			$body = $this->replaceSeeds($body);

			$warnings = \dev\ErrorPhpLib::countErrors();

			$response = $this->send($method, $route, $body, $get);

		} catch(\Throwable $e) {
			throw new \Exception('Création de l\'élément provisoire refusée avant '.$method.' '.$route.' : '.$e->getMessage(), previous: $e);
		}

		$response['warnings'] = \dev\ErrorPhpLib::countErrors() - $warnings;

		// Une route qui lève dans sa transaction la laisse ouverte, une route qui valide la ferme : la
		// pile revient à la seule transaction du test, annulée puis rouverte
		$this->getTransactionModel()->rollBack();
		$this->getTransactionModel()->beginTransaction();

		return $response;

	}

	/** L'appel lui-même, dont la réponse porte les exceptions que l'API a tracées (getExceptions()). */
	private function send(string $method, string $route, array $body, array $get): array {

		$from = count(\dev\ErrorPhpLib::listErrors());

		try {
			$response = $this->callApi($method, $route, body: $body, get: $get);
		} catch(\Throwable $e) {
			// Tracée comme ApiRoute::run() trace celles qu'il attrape, pour que getExceptions() la lise sous la même forme
			\dev\ErrorPhpLib::handle($e);
			$response = ['status' => 500, 'body' => NULL];
		}

		// Un refus de code 500 (`ApiException`) ne lève rien que le journal garde : son corps dit ce qui s'est passé
		$response['exceptions'] = ($response['status'] === 500) ? ($this->getExceptions($from) ?? json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : '';

		return $response;

	}

	/**
	 * Les exceptions tracées depuis la position `$from` du journal de `\dev\ErrorPhpLib`, ou NULL s'il n'y en a aucune. La
	 * réponse d'un 500 ne dit rien de son exception (`ApiRoute::run()`), et le journal du processus garde chaque exception,
	 * la base non : elle cesse d'écrire passé un plafond d'erreurs par processus, et une transaction perdue envoie
	 * l'erreur dans un fichier d'attente.
	 *
	 * Le journal masque déjà les valeurs que MySQL cite. La requête, qui porte les nombres en clair, n'est pas reprise :
	 * la première ligne hors du cadriciel dit laquelle c'était.
	 */
	private function getExceptions(int $from): ?string {

		$exceptions = [];

		foreach(array_slice(\dev\ErrorPhpLib::listErrors(), $from) as [$eError, $cErrorTrace]) {

			$message = explode(\dev\ErrorPhpLib::SQL_STATEMENT, $eError['message'])[0];

			$exceptions[] = match($eError['type']) {
				// Un avertissement PHP se relève sous `avertissement`, pas ici
				Error::PHP => NULL,
				Error::EXCEPTION => $eError['class'].' « '.$message.' » en '.$this->getPlace($eError['file'], $eError['line'], $cErrorTrace),
				// Une action inattendue n'a pas de classe, et son fichier arrive déjà relatif au dépôt, barre de tête comprise
				Error::UNEXPECTED => Error::UNEXPECTED.' « '.$message.' » en '.$this->getPlace(LIME_DIRECTORY.$eError['file'], $eError['line'], $cErrorTrace),
				// Un contrôle d'intégrité n'a ni classe ni fichier
				Error::INTEGRITY => Error::INTEGRITY.' « '.$message.' »',
			};

		}

		$exceptions = array_filter($exceptions);

		return ($exceptions === []) ? NULL : implode(', puis ', $exceptions);

	}

	/** Le fichier et la ligne, puis le premier appelant hors du cadriciel quand l'erreur y naît. */
	private function getPlace(string $file, int $line, \Collection $cErrorTrace): string {

		$place = substr($file, strlen(LIME_DIRECTORY) + 1).':'.$line;

		if(str_starts_with($file, LIME_DIRECTORY.'/framework/') === FALSE) {
			return $place;
		}

		foreach($cErrorTrace as $eErrorTrace) {

			if($eErrorTrace['file'] !== NULL and str_starts_with($eErrorTrace['file'], LIME_DIRECTORY.'/framework/') === FALSE) {
				return $place.', appelé en '.substr($eErrorTrace['file'], strlen(LIME_DIRECTORY) + 1).':'.$eErrorTrace['line'];
			}

		}

		return $place;

	}

	/**
	 * Chaque référence provisoire de la valeur remplacée par l'élément recréé pour l'appel, ses propres
	 * références recréées avant lui.
	 */
	private function replaceSeeds(mixed $value): mixed {

		if(is_array($value)) {
			return array_map($this->replaceSeeds(...), $value);
		}

		if(is_int($value) === FALSE or array_key_exists($value, $this->seeds) === FALSE) {
			return $value;
		}

		if(array_key_exists($value, $this->created) === FALSE) {

			[, $method, $route, $data] = $this->seeds[$value];

			if($method === 'POST') {
				$response = $this->send('POST', $route, $this->replaceSeeds($data), []);
				$id = $response['body']['id'] ?? NULL;
			} else {
				$response = $this->send('GET', $route, [], $this->replaceSeeds($data));
				$id = $response['body']['list'][0]['id'] ?? NULL;
			}

			if(is_int($id) === FALSE) {
				throw new \Exception($method.' '.$route.' répond '.$response['status'].' : '.($response['status'] === 500 ? $response['exceptions'] : json_encode($response['body'])));
			}

			$this->created[$value] = $id;

		}

		return $this->created[$value];

	}

	/**
	 * L'élément relu, où chaque référence à un élément recréé pour l'appel reprend sa référence
	 * provisoire : l'appel suivant le recrée sous un autre identifiant.
	 */
	private function restoreSeeds(array $read, array $schema): array {

		$seeds = array_flip($this->created);

		foreach($schema['properties'] ?? [] as $property => $propertySchema) {

			if(
				array_key_exists($property, $read) === FALSE or
				preg_match('/élément `([A-Za-z]+)`/u', $propertySchema['description'] ?? '') === 0
			) {
				continue;
			}

			if(is_int($read[$property])) {
				$read[$property] = $seeds[$read[$property]] ?? $read[$property];
			} else if(is_array($read[$property]) and array_is_list($read[$property])) {
				$read[$property] = array_map(fn($id) => is_int($id) ? ($seeds[$id] ?? $id) : $id, $read[$property]);
			}

		}

		return $read;

	}

	/**
	 * Crée un élément du schéma par l'exemple de sa création, ou le lit dans sa liste filtrée par un
	 * élément que le tour a créé, ou rend la raison pour laquelle le tour ne le peut pas.
	 */
	private function seed(string $schema, string $empty): array|string {

		$causes = [$empty];

		[$route, $request] = $this->getCreation($schema);

		if($route === NULL) {
			$causes[] = 'aucune création ne rend '.$schema;
		} else {

			[$response, $body] = $this->callExample('POST', $route, $request, $this->getExample($request));

			// Un champ que la route exige sans le publier (KNOWN, `champ`) est rempli, pour créer l'élément
			// que visent ses autres écritures
			$missing = array_filter(array_map(fn($error) => str_starts_with($error['code'], 'missing_') ? substr($error['code'], strlen('missing_')) : NULL, $this->getErrors($response)));

			if(is_int($response['body']['id'] ?? NULL) === FALSE and $missing !== []) {

				foreach($missing as $property) {

					$first = $this->getFirst(ucfirst($property));

					if(is_array($first)) {
						$body[$property] = $first['id'];
					}

				}

				$response = $this->call('POST', $route, $body);

			}

			if(is_int($response['body']['id'] ?? NULL)) {
				$this->checkCreationReadOnly($route, $request, $body, $response['body']);
				return ['id' => $this->addSeed($schema, 'POST', $route, $body)] + $response['body'];
			}

			// Le refus de l'exemple complété se relève comme celui de l'exemple seul
			$this->check('POST '.$route, '', $response, TRUE);

			$causes[] = 'l\'exemple de POST '.$route.' est refusé ('.($response['status'] === 500 ? '500' : implode(', ', array_column($this->getErrors($response), 'code'))).')';

		}

		// Un élément que crée la création d'un autre, comme les espèces d'un itinéraire, se lit dans la
		// liste filtrée par cet autre
		[$list, $parameters] = $this->lists[$schema] ?? [NULL, []];

		foreach($parameters as $parameter) {

			if(
				preg_match('/élément `([A-Za-z]+)`/u', $parameter['description'] ?? '', $match) === 0 or
				$match[1] === $schema
			) {
				continue;
			}

			$first = $this->getFirst($match[1]);

			if(is_array($first) === FALSE or array_key_exists($first['id'], $this->seeds) === FALSE) {
				continue;
			}

			$get = ['start' => 1, 'limit' => 1, $parameter['name'] => $first['id']];
			$element = $this->call('GET', $list, get: $get)['body']['list'][0] ?? NULL;

			if($element !== NULL) {
				return ['id' => $this->addSeed($schema, 'GET', $list, $get)] + $element;
			}

		}

		return implode(', et ', $causes);

	}

	/** @return array{0: ?string, 1: array} La route qui crée un élément du schéma, et le schéma de son corps. */
	private function getCreation(string $schema): array {

		foreach($this->spec['paths'] as $path => $operations) {

			// Une création qui retrouve l'élément déjà posé à la même date répond 200 (POST rain)
			$created = $operations['post']['responses']['201']['content']['application/json']['schema']['$ref'] ?? $operations['post']['responses']['200']['content']['application/json']['schema']['$ref'] ?? NULL;

			if($created === '#/components/schemas/'.$schema and str_contains($path, '{') === FALSE) {
				return [substr($path, 1), $this->resolve($operations['post']['requestBody']['content']['application/json']['schema'] ?? NULL)];
			}

		}

		return [NULL, []];

	}

	/**
	 * @param string $method POST pour un élément créé par `$data`, GET pour le premier de la liste lue
	 * avec `$data`.
	 */
	private function addSeed(string $schema, string $method, string $route, array $data): int {

		$seed = self::SEED - count($this->seeds);
		$this->seeds[$seed] = [$schema, $method, $route, $data];

		return $seed;

	}

	/** @return array<array{code: string, message: ?string}> */
	private function getErrors(array $response): array {

		if(is_array($response['body']) === FALSE) {
			return [];
		}

		return array_values(array_filter(array_map(
			fn($entry) => (is_array($entry) and isset($entry['code'])) ? ['code' => $entry['code'], 'message' => $entry['message'] ?? NULL] : NULL,
			array_filter($response['body'], is_int(...), ARRAY_FILTER_USE_KEY)
		)));

	}

	private function observe(string $typology, string $route, string $detail = '', string $exceptions = ''): void {

		$entry = trim($typology.' '.$route.' '.$detail);

		if(array_key_exists($entry, self::DATA_REFUSALS)) {
			$this->refused[$entry] = TRUE;
		} else if(array_key_exists($entry, self::IGNORED)) {
			$this->ignored[$entry] = TRUE;
		} else {
			$this->observed[$entry] = $exceptions;
		}

	}

	/**
	 * @param ?string $wrong Le champ qui porte une valeur d'un autre type, que la route doit refuser
	 * par un 400 qui le nomme.
	 */
	private function check(string $route, string $detail, array $response, bool $example, ?string $wrong = NULL): void {

		if($response['status'] === 500) {
			$this->observe('500', $route, $detail, $response['exceptions']);
		} else if($response['warnings'] > 0) {
			$this->observe('avertissement', $route, $detail);
		}

		if($wrong !== NULL and $response['status'] !== 500) {

			if($response['status'] < 400) {
				$this->observe('accepté', $route, $detail);
			} else if($this->isNaming($response, $detail) === FALSE) {
				$this->observe('sans-champ', $route, $detail);
			}

		}

		foreach($this->getErrors($response) as $error) {

			if(str_contains(mb_strtolower($error['message'] ?? ''), 'rechargez')) {
				$this->observe('écran', $route, $error['code']);
			}

			if($example === FALSE) {
				continue;
			}

			if(str_starts_with($error['code'], 'missing_')) {
				$this->observe('champ', $route, $error['code']);
			}

			// Un doublon tient aux données de la structure, pas à l'exemple. Un refus de la route, qui
			// n'est pas une étape de construction, est relevé de même
			if(
				str_ends_with($error['code'], '.duplicate') === FALSE and
				str_starts_with($error['code'], 'missing_') === FALSE and
				$error['code'] !== 'internal_error'
			) {
				$this->observe('exemple', $route, $error['code']);
			}

		}

	}

	/**
	 * Le refus nomme le champ : la propriété, ou un champ de la part ou de l'objet qui porte la valeur,
	 * au singulier comme au pluriel (`Crop::variety.partZero` pour `varieties[].partPercent`). Il
	 * vient d'un 400, ou d'un 404 `unknown_<champ>` : une référence qui n'est pas un nombre ne désigne
	 * aucun élément, et reçoit le refus d'une référence inconnue.
	 */
	private function isNaming(array $response, string $detail): bool {

		$names = [];

		foreach(preg_split('/[.\[\]]+/', $detail, flags: PREG_SPLIT_NO_EMPTY) as $name) {
			$names[] = $name;
			$names[] = preg_replace(['/ies$/', '/s$/'], ['y', ''], $name);
		}

		foreach($this->getErrors($response) as $error) {

			if($response['status'] === 404 and str_starts_with($error['code'], 'unknown_') === FALSE) {
				continue;
			}

			if($response['status'] !== 400 and $response['status'] !== 404) {
				continue;
			}

			foreach($names as $name) {
				if(str_contains($error['code'], $name) or str_contains($error['message'] ?? '', $name)) {
					return TRUE;
				}
			}

		}

		return FALSE;

	}

	/** Les listes de la spécification, par schéma des éléments qu'elles rendent. */
	private function getLists(): array {

		$lists = [];

		foreach($this->spec['paths'] as $path => $operations) {

			$item = $operations['get']['responses']['200']['content']['application/json']['schema']['properties']['list']['items']['$ref'] ?? NULL;

			if($item !== NULL and str_contains($path, '{') === FALSE) {
				$lists[substr($item, strlen('#/components/schemas/'))] ??= [substr($path, 1), $operations['get']['parameters'] ?? []];
			}

		}

		return $lists;

	}

	/**
	 * Le premier élément que rend la liste d'un schéma, ses arguments obligatoires remplis, ou la
	 * raison pour laquelle il n'y en a pas.
	 */
	private function getFirst(string $schema): array|string {

		if(array_key_exists($schema, $this->firsts)) {
			return $this->firsts[$schema];
		}

		if($schema === '') {
			return $this->firsts[$schema] = 'la réponse ne nomme pas l\'élément';
		}

		// Une recherche qui redemande, de proche en proche, l'élément qu'elle cherche, par la liste d'un autre
		// élément ou par l'exemple d'une création, s'arrête là
		$this->firsts[$schema] = 'la recherche de '.$schema.' le demande elle-même';

		if(isset($this->lists[$schema]) === FALSE) {
			$nested = $this->getNested($schema);

			return $this->firsts[$schema] = $this->getReferenced($schema) ?? (is_array($nested) ? $nested : $this->seed($schema, $nested));
		}

		// Une création qui demande, de proche en proche, l'élément qu'elle crée s'arrête là
		$this->firsts[$schema] = 'la création de '.$schema.' le demande elle-même';

		[$route, $parameters] = $this->lists[$schema];

		$get = ['start' => 1, 'limit' => 1];

		foreach($parameters as $parameter) {

			if($parameter['required'] ?? FALSE) {
				$get[$parameter['name']] = match($parameter['name']) {
					'season' => \Clock::year(),
					'dateFrom' => '2000-01-01',
					'dateTo' => \Clock::year().'-12-31',
					default => $parameter['schema']['example'] ?? ($parameter['schema']['enum'][0] ?? 1)
				};
			}

		}

		return $this->firsts[$schema] = ($this->call('GET', $route, get: $get)['body']['list'][0] ?? $this->seed($schema, 'GET '.$route.' ne rend rien'));

	}

	/**
	 * Un élément qu'aucune liste de la structure ne rend, lu dans la liste d'un autre élément
	 * (lesson/{id}/blocksList), par le premier de celui-ci. Il doit se relire par la route de son
	 * schéma, quand elle existe : market/{id}/itemsList rend des lignes de marché, que saleItem/{id} ne
	 * lit pas.
	 *
	 * @return array|string L'élément, ou ce que le tour a lu sans le trouver.
	 */
	private function getNested(string $schema): array|string {

		$read = NULL;
		$causes = [];

		foreach($this->spec['paths'] as $path => $operations) {

			if(
				preg_match('#^/[a-zA-Z]+/\{id\}$#', $path) and
				($operations['get']['responses']['200']['content']['application/json']['schema']['$ref'] ?? NULL) === '#/components/schemas/'.$schema
			) {
				$read = substr($path, 1);
			}

		}

		foreach($this->spec['paths'] as $path => $operations) {

			$item = $operations['get']['responses']['200']['content']['application/json']['schema']['properties']['list']['items']['$ref'] ?? NULL;

			if($item !== '#/components/schemas/'.$schema or preg_match('#^(/[a-zA-Z]+/\{id\})/[a-zA-Z]+$#', $path, $match) === 0) {
				continue;
			}

			$parentSchema = substr($this->spec['paths'][$match[1]]['get']['responses']['200']['content']['application/json']['schema']['$ref'] ?? '', strlen('#/components/schemas/'));

			if($parentSchema === '' or $parentSchema === $schema) {
				continue;
			}

			$parent = $this->getFirst($parentSchema);

			if(is_array($parent) === FALSE) {
				$causes[] = 'GET '.substr($path, 1).' n\'a aucun '.$parentSchema.' à lire';
				continue;
			}

			$causes[] = 'GET '.substr($path, 1).' ne rend rien'.($read === NULL ? '' : ' que GET '.$read.' relise');

			foreach($this->call('GET', substr($path, 1), get: ['id' => $parent['id'], 'start' => 1, 'limit' => 10])['body']['list'] ?? [] as $element) {

				if($read === NULL or isset($this->call('GET', $read, get: ['id' => $element['id']])['body']['id'])) {
					return $element;
				}

			}

		}

		return ($causes === []) ? 'aucune liste ne rend '.$schema : implode(', ', $causes);

	}

	/**
	 * Un élément qu'aucune liste ne rend, comme un utilisateur (objet partagé, sans route), lu dans une
	 * liste dont les éléments le désignent : l'utilisateur d'un membre de l'équipe (teammateList).
	 */
	private function getReferenced(string $schema): ?array {

		if($schema === '') {
			return NULL;
		}

		foreach($this->lists as $item => [$route, $parameters]) {

			if(array_filter($parameters, fn($parameter) => $parameter['required'] ?? FALSE) !== []) {
				continue;
			}

			foreach($this->resolve($this->spec['components']['schemas'][$item] ?? NULL)['properties'] ?? [] as $property => $propertySchema) {

				if(str_contains($propertySchema['description'] ?? '', 'élément `'.$schema.'`') === FALSE) {
					continue;
				}

				$id = $this->call('GET', $route, get: ['start' => 1, 'limit' => 1])['body']['list'][0][$property] ?? NULL;

				if(is_int($id)) {
					return ['id' => $id];
				}

			}

		}

		return NULL;

	}

	/** Le corps d'exemple d'une écriture, chaque référence d'exemple remplacée par un élément de la structure. */
	private function getExample(array $schema): array {

		$body = [];

		foreach($schema['properties'] ?? [] as $property => $propertySchema) {

			if($propertySchema['readOnly'] ?? FALSE) {
				continue;
			}

			$value = $propertySchema['example'] ?? (($propertySchema['nullable'] ?? FALSE) ? NULL : ($propertySchema['enum'][0] ?? NULL));

			$body[$property] = $this->replaceReferences($value, $propertySchema);

		}

		return $body;

	}

	/** Chaque référence de la valeur, jusque dans les parts d'une liste et les champs d'un objet. */
	private function replaceReferences(mixed $value, mixed $schema): mixed {

		$schema = $this->resolve($schema);

		if($value === NULL) {
			return NULL;
		}

		if(preg_match('/élément `([A-Za-z]+)`/u', $schema['description'] ?? '', $match)) {

			$first = $this->getFirst($match[1]);

			if(is_array($first) === FALSE) {
				return $value;
			}

			return is_array($value) ? [$first['id']] : $first['id'];

		}

		if(is_array($value) and array_is_list($value) and isset($schema['items'])) {
			return array_map(fn($item) => $this->replaceReferences($item, $schema['items']), $value);
		}

		if(is_array($value) and isset($schema['properties'])) {

			foreach($value as $property => $item) {

				if(isset($schema['properties'][$property])) {
					$value[$property] = $this->replaceReferences($item, $schema['properties'][$property]);
				}

			}

		}

		return $value;

	}

	/**
	 * Les valeurs d'un autre type que celui que la documentation annonce, chacune avec le chemin du
	 * champ qu'elle remplace : la propriété elle-même, puis une part de la liste, puis un champ de
	 * l'objet. Une liste n'envoie qu'une part, celle relue ou celle de l'exemple, dont un seul champ
	 * change. Un nombre ou un booléen reçoit une chaîne et un tableau, une chaîne un tableau.
	 *
	 * @return array<array{0: string, 1: mixed}>
	 */
	private function getWrongValues(array $schema, mixed $base, int $depth = 0): array {

		$schema = $this->resolve($schema);
		$type = $schema['type'] ?? (isset($schema['properties']) ? 'object' : NULL);

		$values = match($type) {
			'string' => [['', ['x']]],
			'array', 'object' => [['', 'x']],
			default => [['', 'x'], ['', ['x']]]
		};

		if($depth >= 3) {
			return $values;
		}

		if($type === 'array' and isset($schema['items'])) {

			$items = $this->resolve($schema['items']);

			if(is_array($base) and array_is_list($base) and $base !== []) {
				$item = $base[0];
			} else if(($items['properties'] ?? []) !== []) {
				$item = $this->getExample($items);
			} else {
				$item = $items['example'] ?? NULL;
			}

			foreach($this->getWrongValues($items, $item, $depth + 1) as [$path, $value]) {
				$values[] = ['[]'.$path, [$value]];
			}

		}

		if($type === 'object' and ($schema['properties'] ?? []) !== []) {

			$object = (is_array($base) and array_is_list($base) === FALSE) ? $base : $this->getExample($schema);

			foreach($schema['properties'] as $property => $propertySchema) {

				if($propertySchema['readOnly'] ?? FALSE) {
					continue;
				}

				foreach($this->getWrongValues($propertySchema, $object[$property] ?? NULL, $depth + 1) as [$path, $value]) {
					$values[] = ['.'.$property.$path, [$property => $value] + $object];
				}

			}

		}

		return $values;

	}

	private function sendProperty(string $route, array $get, string $property, mixed $value, array $read, array $full): array {

		$response = $this->call('PUT', $route, ['properties' => [$property], $property => $value], $get);

		$errors = $this->getErrors($response);

		if(($errors[0]['code'] ?? NULL) !== 'property_together') {
			return $response;
		}

		// Le groupe se lit dans le message, seule trace qu'en garde la réponse, mot à mot : `plant` est
		// aussi dans `plantSpacing`
		preg_match_all('/[A-Za-z]+/', $errors[0]['message'] ?? '', $words);

		$group = array_intersect_key($full, array_flip($words[0]));

		$body = ['properties' => array_keys($group)];

		foreach(array_keys($group) as $member) {
			$body[$member] = ($member === $property) ? $value : ($read[$member] ?? NULL);
		}

		return $this->call('PUT', $route, $body, $get);

	}

	private function tourPut(string $path, array $operation): void {

		$route = substr($path, 1);
		$label = 'PUT '.$route;

		$schema = $this->resolve($operation['requestBody']['content']['application/json']['schema']['oneOf'][0] ?? NULL);
		$readSchema = substr($operation['responses']['200']['content']['application/json']['schema']['$ref'] ?? '', strlen('#/components/schemas/'));

		// Une écriture d'une partie de l'élément (chapter/{id}/lessonsOrder) vise l'élément de son chemin
		if($readSchema === '' and preg_match('#^(/[a-zA-Z]+/\{id\})/[a-zA-Z]+$#', $path, $match)) {
			$readSchema = substr($this->spec['paths'][$match[1]]['get']['responses']['200']['content']['application/json']['schema']['$ref'] ?? '', strlen('#/components/schemas/'));
		}

		// Un élément seul de la structure (system) se lit sans liste ni identifiant
		if(str_contains($route, '{id}')) {

			$first = $this->getFirst($readSchema);

			if(is_string($first)) {
				$this->unreached[$label] = $first;
				return;
			}

			$get = ['id' => $first['id']];

		} else {
			$get = [];
		}

		// Une écriture d'une partie de l'élément (note/{id}/pinned) relit l'élément entier sur son chemin
		$readPath = $path;

		if(($this->spec['paths'][$path]['get']['responses']['200']['content']['application/json']['schema']['$ref'] ?? NULL) !== '#/components/schemas/'.$readSchema) {
			$readPath = preg_replace('#/[a-zA-Z]+$#', '', $path);
		}

		$read = $this->call('GET', substr($readPath, 1), get: $get)['body'];

		if(is_array($read) === FALSE or ($get !== [] and isset($read['id']) === FALSE)) {
			$this->unreached[$label] = 'GET '.substr($readPath, 1).' ne relit pas l\'élément '.$readSchema;
			return;
		}

		$read = $this->restoreSeeds($read, $schema);

		$this->covered[$label] = TRUE;

		$full = [];

		foreach($schema['properties'] ?? [] as $property => $propertySchema) {
			$full[$property] = array_key_exists($property, $read) ? $read[$property] : ($propertySchema['example'] ?? NULL);
		}

		foreach($schema['properties'] ?? [] as $property => $propertySchema) {

			$response = $this->sendProperty($route, $get, $property, $full[$property], $read, $full);

			$this->check($label, $property, $response, FALSE);

			// Le refus d'une valeur d'un autre type ne se juge que sur un élément qui accepte la valeur relue
			$wrong = ($response['status'] < 400) ? $property : NULL;

			foreach($this->getWrongValues($propertySchema, $full[$property]) as [$suffix, $value]) {
				$this->check($label, $property.$suffix, $this->sendProperty($route, $get, $property, $value, $read, $full), FALSE, $wrong);
			}

			if($wrong !== NULL) {
				$this->checkWritten($label, $route, $get, $property, $propertySchema, $read, $full);
			}

		}

		$response = $this->call('PUT', $route, $full, $get);

		$this->check($label, '(corps relu)', $response, FALSE);

		// Une route sans modification partielle publiée ne lit pas `properties`, et un élément qui refuse
		// toute modification (412) refuse avant de lire le corps
		if(
			count($operation['requestBody']['content']['application/json']['schema']['oneOf'] ?? []) < 2 or
			$response['status'] === 412
		) {
			return;
		}

		$property = array_key_first($full);

		if($property !== NULL) {
			$this->checkShape($label, 'properties en chaîne', $this->call('PUT', $route, ['properties' => $property, $property => $full[$property]], $get), 'properties_not_list');
		}

		$readOnly = array_find(array_keys(array_diff_key($read, $schema['properties'] ?? [], ['id' => TRUE])), fn($key) => is_string($key));

		if($readOnly !== NULL) {

			$this->checkShape($label, 'lecture seule', $this->call('PUT', $route, ['properties' => [$readOnly], $readOnly => $read[$readOnly]], $get), 'property_not_allowed');

			// Renvoyé avec le corps complet, comme un client renvoie l'élément qu'il a lu, il est accepté
			$response = $this->call('PUT', $route, $full + [$readOnly => $read[$readOnly]], $get);

			if(in_array('property_unknown', array_column($this->getErrors($response), 'code'), TRUE)) {
				$this->observe('forme', $label, 'lecture seule (corps relu)');
			}

		}

		// Avec une autre valeur que celle relue, un champ que la route n'écrit pas est refusé
		foreach(array_diff_key($read, $schema['properties'] ?? [], ['id' => TRUE]) as $key => $value) {

			$propertySchema = is_string($key) ? ($this->spec['components']['schemas'][$readSchema]['properties'][$key] ?? NULL) : NULL;
			$other = ($propertySchema === NULL) ? NULL : $this->getOtherValue($propertySchema, $value);

			if($other === NULL) {
				continue;
			}

			if($this->call('PUT', $route, $full + [$key => $other], $get)['status'] < 400) {
				$this->observe('ignoré', $label, $key);
			}

		}

		$this->checkShape($label, 'clé inconnue', $this->call('PUT', $route, $full + ['zzzUnknown' => 1], $get), 'property_unknown');

	}

	/**
	 * Une propriété que la route accepte avec sa valeur relue, envoyée avec une autre valeur : acceptée, la
	 * route doit la relire telle qu'elle l'a reçue. Un nombre se compare à 0,0001 près, l'arrondi
	 * à 4 décimales de `ModuleApi::isSameValue()` ; le tour n'envoie ici que des valeurs scalaires (getOtherValue()).
	 */
	private function checkWritten(string $label, string $route, array $get, string $property, array $propertySchema, array $read, array $full): void {

		$other = $this->getOtherValue($propertySchema, $full[$property]);

		if($other === NULL) {
			return;
		}

		$response = $this->sendProperty($route, $get, $property, $other, $read, $full);

		if(
			$response['status'] >= 400 or
			is_array($response['body']) === FALSE or
			array_key_exists($property, $response['body']) === FALSE
		) {
			return;
		}

		$written = $response['body'][$property];

		if(is_int($other) or is_float($other)) {
			$isSame = ((is_int($written) or is_float($written)) and abs((float)$written - (float)$other) < 0.0001);
		} else {
			$isSame = ($written === $other);
		}

		if($isSame === FALSE) {
			$this->observe('non-écrit', $label, $property);
		}

	}

	/**
	 * Un champ que la lecture rend et que le corps publié de la création ne porte pas est en lecture seule :
	 * la création le refuse (`property_not_written`), au lieu de l'ignorer derrière un 2xx. Un corps dont les
	 * champs dépendent de l'élément envoyé réunit plusieurs branches, et la création ignore alors toute clé
	 * connue qu'il ne liste pas (`ModuleApi::getPropertiesReadOnly()`), comme le dit la référence.
	 * Le corps renvoyé est celui qui vient de créer l'élément : le refus doit tomber avant toute écriture,
	 * et un autre refus (un nom déjà pris) dit que la clé a passé.
	 */
	private function checkCreationReadOnly(string $route, array $request, array $body, array $read): void {

		if(
			str_starts_with($request['description'] ?? '', 'Les champs acceptés dépendent de l\'élément envoyé') or
			($request['properties'] ?? []) === []
		) {

			if(array_key_exists('POST '.$route, self::CREATION_READ_ONLY_OUTSIDE)) {
				$this->outside['POST '.$route] = TRUE;
			} else {
				$this->observe('hors-règle', 'POST '.$route);
			}

			return;

		}

		foreach(array_diff_key($read, $request['properties']) as $key => $value) {

			$codes = array_column($this->getErrors($this->call('POST', $route, $body + [$key => $value])), 'code');

			if(in_array('property_not_written', $codes, TRUE) === FALSE) {
				$this->observe('ignoré', 'POST '.$route, (string)$key);
			}

		}

	}

	/** Une forme de corps refusée par le socle : 400 sous ce code, jamais 500. */
	private function checkShape(string $route, string $detail, array $response, string $code): void {

		if($response['status'] === 500) {
			$this->observe('500', $route, $detail, $response['exceptions']);
		} else if($response['status'] !== 400 or ($this->getErrors($response)[0]['code'] ?? NULL) !== $code) {
			$this->observe('forme', $route, $detail);
		}

	}

	private function tourWrite(string $method, string $path, array $operation): void {

		$route = substr($path, 1);
		$label = $method.' '.$route;

		$get = [];

		if(str_contains($route, '{id}')) {

			$readPath = preg_replace('#/[a-zA-Z]+$#', '', $path);
			$readSchema = substr($this->spec['paths'][$readPath]['get']['responses']['200']['content']['application/json']['schema']['$ref'] ?? '', strlen('#/components/schemas/'));
			$first = $this->getFirst($readSchema);

			if(is_string($first)) {
				$this->unreached[$label] = $first;
				return;
			}

			$get = ['id' => $first['id']];

		}

		$this->covered[$label] = TRUE;

		$schema = $this->resolve($operation['requestBody']['content']['application/json']['schema'] ?? NULL);

		[$response, $example] = $this->callExample($method, $route, $schema, $this->getExample($schema), $get);

		$this->check($label, '', $response, TRUE);

		// Un exemple qui lève ou avertit déjà ne dit rien de plus sur les champs un à un
		if($response['status'] === 500 or $response['warnings'] > 0) {
			return;
		}

		// Le refus d'une valeur d'un autre type ne se juge que sur un exemple accepté
		$isAccepted = ($response['status'] < 400);

		if($method === 'POST' and $isAccepted and str_contains($route, '{') === FALSE) {
			$this->tourUnpublished($label, $route, $operation, $schema, $example);
		}

		foreach($schema['properties'] ?? [] as $property => $propertySchema) {

			if($propertySchema['readOnly'] ?? FALSE) {
				continue;
			}

			foreach($this->getWrongValues($propertySchema, $example[$property] ?? NULL) as [$suffix, $value]) {
				$this->check($label, $property.$suffix, $this->call($method, $route, [$property => $value] + $example, $get), FALSE, $isAccepted ? $property : NULL);
			}

		}

	}

	/**
	 * Envoie le corps d'exemple. Le corps d'une union réunit les champs de branches qui s'excluent (une
	 * intervention à faire n'écrit pas `done`), et une modification refuse une clé que sa branche n'écrit pas
	 * quand sa valeur n'est pas celle relue (`property_not_written`) : la clé refusée sort du corps, qui est
	 * renvoyé. Une création ignore une clé d'une autre branche, et hors union ce refus reste celui de
	 * l'exemple : il est alors relevé sous `exemple`.
	 *
	 * @return array{0: array, 1: array} La réponse, et le corps qui l'a reçue.
	 */
	private function callExample(string $method, string $route, array $schema, array $body, array $get = []): array {

		$response = $this->call($method, $route, $body, $get);

		// Le générateur annonce l'union dans la description du corps (ApiDocLib::buildResourceSchemas())
		if(
			$method === 'POST' or
			str_starts_with($schema['description'] ?? '', 'Les champs acceptés dépendent de l\'élément envoyé') === FALSE
		) {
			return [$response, $body];
		}

		while(($property = $this->getNotWritten($response, $body)) !== NULL) {
			unset($body[$property]);
			$response = $this->call($method, $route, $body, $get);
		}

		return [$response, $body];

	}

	/** La clé du corps que le refus `property_not_written` nomme, ou NULL. */
	private function getNotWritten(array $response, array $body): ?string {

		foreach($this->getErrors($response) as $error) {

			if($error['code'] !== 'property_not_written') {
				continue;
			}

			foreach(array_keys($body) as $property) {

				if(preg_match('/ '.preg_quote((string)$property, '/').'\b/', $error['message'] ?? '') === 1) {
					return $property;
				}

			}

		}

		return NULL;

	}

	/**
	 * Les champs que l'élément créé relit sans que le corps de la création les publie, chacun avec une
	 * valeur autre que celle que la création pose sans lui, envoyés tous ensemble avec chaque corps
	 * de base, puis un à un quand le corps est refusé. Un champ que la création garde est relevé.
	 */
	private function tourUnpublished(string $label, string $route, array $operation, array $schema, array $example): void {

		$responses = $operation['responses'];
		$readSchema = $this->resolve($responses['201']['content']['application/json']['schema'] ?? $responses['200']['content']['application/json']['schema'] ?? NULL);

		$unpublished = array_diff_key($readSchema['properties'] ?? [], $schema['properties'] ?? [], ['id' => TRUE]);

		if($unpublished === []) {
			return;
		}

		$bases = [$example];

		foreach($schema['properties'] ?? [] as $property => $propertySchema) {

			foreach($propertySchema['enum'] ?? [] as $value) {

				if($value !== ($example[$property] ?? NULL)) {
					$bases[] = [$property => $value] + $example;
				}

			}

		}

		foreach($bases as $base) {

			$created = $this->call('POST', $route, $base)['body'];

			if(is_array($created) === FALSE or isset($created['id']) === FALSE) {
				continue;
			}

			$values = [];

			foreach($unpublished as $property => $propertySchema) {

				$value = $this->getOtherValue($propertySchema, $created[$property] ?? NULL);

				if($value !== NULL) {
					$values[$property] = $value;
				}

			}

			if($values === []) {
				continue;
			}

			$response = $this->call('POST', $route, $values + $base);

			// Un corps refusé ne dit rien de ses champs, chacun est alors renvoyé seul
			if($response['status'] < 400) {
				$this->observeUnpublished($label, $response, $values);
			} else {

				foreach($values as $property => $value) {
					$this->observeUnpublished($label, $this->call('POST', $route, [$property => $value] + $base), [$property => $value]);
				}

			}

		}

	}

	private function observeUnpublished(string $label, array $response, array $values): void {

		if($response['status'] >= 400 or is_array($response['body']) === FALSE) {
			return;
		}

		foreach($values as $property => $value) {

			if(array_key_exists($property, $response['body']) === FALSE) {
				continue;
			}

			$read = $response['body'][$property];

			// Un nombre se relit parfois en décimal (2.0 pour 2)
			if((is_int($value) or is_float($value)) and (is_int($read) or is_float($read))) {
				$kept = ((float)$read === (float)$value);
			} else {
				$kept = ($read === $value);
			}

			if($kept) {
				$this->observe('non-publié', $label, $property);
			}

		}

	}

	/**
	 * Une valeur du schéma autre que celle que l'élément porte, ou NULL pour un champ dont le tour ne
	 * sait pas proposer une autre valeur valide : une liste, un objet, une date, ou une référence qu'il
	 * ne trouve pas dans la structure.
	 */
	private function getOtherValue(array $schema, mixed $current): mixed {

		$schema = $this->resolve($schema);

		if(isset($schema['enum'])) {
			return array_values(array_filter($schema['enum'], fn($value) => $value !== NULL and $value !== $current))[0] ?? NULL;
		}

		if(preg_match('/élément `([A-Za-z]+)`/u', $schema['description'] ?? '', $match)) {

			$first = $this->getFirst($match[1]);

			if(
				is_array($first) === FALSE or
				array_key_exists($first['id'], $this->seeds) or
				$first['id'] === $current
			) {
				return NULL;
			}

			return $first['id'];

		}

		$minimum = $schema['minimum'] ?? 1;
		$maximum = $schema['maximum'] ?? PHP_INT_MAX;

		$value = match($schema['type'] ?? NULL) {
			'integer' => is_int($current) ? $current + 1 : (int)ceil($minimum) + 1,
			'number' => (is_int($current) or is_float($current)) ? $current + 1 : (int)ceil($minimum) + 1,
			'boolean' => ($current !== TRUE),
			'string' => isset($schema['format']) ? NULL : ($current === 'x' ? 'y' : 'x'),
			default => NULL
		};

		if((is_int($value) or is_float($value)) and $value > $maximum) {
			return NULL;
		}

		return $value;

	}

	public function testTour(): void {

		\mail\MailSetting::$devSendOnly = [];

		$this->spec = $this->getSpec();
		$this->lists = $this->getLists();

		$published = [];

		foreach($this->spec['paths'] as $path => $operations) {

			foreach(['put', 'post', 'patch'] as $method) {

				if(isset($operations[$method]) === FALSE) {
					continue;
				}

				$label = strtoupper($method).' '.substr($path, 1);
				$published[$label] = TRUE;

				if(array_key_exists($label, self::EXTERNAL)) {
					continue;
				}

				if($method === 'put') {
					$this->tourPut($path, $operations[$method]);
				} else {
					$this->tourWrite(strtoupper($method), $path, $operations[$method]);
				}

			}

		}

		// Une route nommée qui n'est plus publiée n'excuse plus rien, et ne se relève pas : une écriture
		// d'un lot que l'arbre ne porte pas encore se nomme ainsi d'avance
		$silent = array_diff_key($published, $this->covered, self::EXTERNAL, self::UNREACHED);
		$played = array_intersect_key(self::UNREACHED, $this->covered);

		$this->assertEquals([], array_keys($silent), 'écritures publiées ni jouées ni nommées, à rendre jouables ou à nommer dans UNREACHED avec leur cause : '.implode(', ', array_map(fn($label) => $label.' ('.($this->unreached[$label] ?? '?').')', array_keys($silent))));
		$this->assertEquals([], array_keys($played), 'écritures de UNREACHED que le tour joue désormais, à retirer de la liste : '.implode(', ', array_keys($played)));

		$changed = array_keys(array_filter(self::UNREACHED, fn(string $reason, string $label) => isset($this->unreached[$label]) and $reason !== ucfirst($this->unreached[$label]).'.', ARRAY_FILTER_USE_BOTH));

		$this->assertEquals([], $changed, 'écritures de UNREACHED dont la raison n\'est plus celle que le tour donne, à réécrire : '.implode(', ', array_map(fn($label) => $label.' ('.$this->unreached[$label].')', $changed)));

		$known = array_flip(self::KNOWN);

		$new = array_keys(array_diff_key($this->observed, $known));

		// Un défaut ne s'affirme que sur une route jouée : une entrée sur une route que le tour ne joue pas
		// est périmée comme une entrée que le tour ne voit plus
		$stale = array_values(array_diff(self::KNOWN, array_keys($this->observed)));

		$this->assertEquals([], $new, 'défauts nouveaux, à corriger ou à porter dans KNOWN avec leur lot : '.implode(', ', array_map(fn($entry) => $entry.($this->observed[$entry] === '' ? '' : ' ('.$this->observed[$entry].')'), $new)));
		$this->assertEquals([], $stale, 'défauts de KNOWN que le tour ne voit plus, ou sur une route qu\'il ne joue pas, à retirer de la liste : '.implode(', ', $stale));

		$staleRefusals = array_keys(array_diff_key(self::DATA_REFUSALS, $this->refused));
		$staleIgnored = array_keys(array_diff_key(self::IGNORED, $this->ignored));

		$this->assertEquals([], $staleRefusals, 'refus de DATA_REFUSALS que le tour ne voit plus, à retirer de la liste : '.implode(', ', $staleRefusals));
		$this->assertEquals([], $staleIgnored, 'champs de IGNORED que le tour ne voit plus acceptés, à retirer de la liste : '.implode(', ', $staleIgnored));

		$staleOutside = array_keys(array_diff_key(self::CREATION_READ_ONLY_OUTSIDE, $this->outside));

		$this->assertEquals([], $staleOutside, 'créations de CREATION_READ_ONLY_OUTSIDE que le tour n\'écarte plus, à retirer de la liste : '.implode(', ', $staleOutside));

	}

}
?>
