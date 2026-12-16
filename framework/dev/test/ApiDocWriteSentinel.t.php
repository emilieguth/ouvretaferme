<?php
namespace dev;

/**
 * Ce qu'un client de l'API ne peut pas deviner sans lire le code, relevé dans les sources.
 *
 * **De quoi c'est l'inventaire.** Deux règles, nées du signalement d'un intégrateur sur le bac à
 * sable le 25/11 :
 *
 * - `routeMessage` : les refus qu'une route lève par `new \ApiException()` sans arguments. Leur message
 *   sort tel qu'écrit dans la route, en anglais (`ApiException::getOutputMessage()`, framework/core/Api.php),
 *   là où les refus de `build()` et du socle sortent en français. « Missing customer » sur POST invoice et
 *   « Unknown plant » sur POST sequence en sont venus.
 * - `writeShape` : les champs d'écriture que la spécification publie en objet sans propriétés, ou en
 *   liste sans type d'élément (\dev\ApiDocLib::buildOpenApiSpec()). Le client n'y lit pas la forme
 *   attendue, et l'apprend par le refus.
 *
 * Le source fait foi : un refus relevé se traduit et un champ relevé se décrit dans `apiFields()` de
 * l'observateur `ui/Dev.o.php` de son package. La déclaration ne fait que baisser. Le tour des routes
 * d'écriture (ApiWriteTourTest) éprouve les mêmes routes en les appelant.
 *
 * Lancement : dev/test package=dev file=ApiDocWriteSentinel
 */
class ApiDocWriteSentinelTest extends SentinelTest {

	/**
	 * Les refus en anglais le 25/11, un par code et par fichier, avec le message qu'ils rendent. Leur
	 * traduction passe par le cadriciel : `getOutputMessage()` ne cherche l'entrée `Api::<code>` de
	 * framework/api/ui/Alert.u.php que pour une exception levée avec des arguments.
	 */
	const ROUTE_MESSAGE = [
		'accounting/asset/api/Asset_0_1beta.a.php:accept_update_all' => '« Can not update an asset which is already amortized or depreciated on a closed financial year »',
		'accounting/asset/api/Asset_0_1beta.a.php:fiscal_amortization_before' => '« Can not update an asset which declares fiscal amortization before its reputed period »',
		'accounting/financialYear/api/FinancialYear_0_1beta.a.php:no_fec' => '« A cash receipts financial year has no FEC »',
		'accounting/financialYear/api/FinancialYear_0_1beta.a.php:no_document' => '« This document has not been generated »',
		'accounting/financialYear/api/FinancialYear_0_1beta.a.php:max_financial_year_open' => '« Cannot create a new financial year as there are already <n> financial years open », relevé le 06/12 par le motif concaténé',
		'accounting/financialYear/api/FinancialYear_0_1beta.a.php:no_*' => '« A cash receipts financial year has no <ledger|balance> » (no_ledger, no_balance), relevé le 06/12 par le motif concaténé',
		'accounting/invoicing/api/Invoicing_0_1beta.a.php:accept_pdp' => '« Electronic invoicing is not enabled »',
		'accounting/proof/api/Proof_0_1beta.a.php:no_content' => '« This file has not been kept »',
		'accounting/proof/api/Proof_0_1beta.a.php:accept_create' => '« Can not create » ou « Can not add a page »',
		'accounting/proof/api/Proof_0_1beta.a.php:missing_file_name' => '« Missing fileName »',
		'accounting/proof/api/Proof_0_1beta.a.php:accept_proof' => '« Proofs are disabled »',
		'accounting/proof/api/Proof_0_1beta.a.php:tos_pending' => '« The user who created this key or authorized this application must accept the latest terms of use and terms of sale of Ouvretaferme before proofs can be read »',
		'accounting/proof/api/Proof_0_1beta.a.php:missing_content' => '« Missing content »',
		'base/hr/api/Presence_0_1beta.a.php:last_presence_not_deletable' => '« The last presence of a teammate can only be deleted from the web interface »',
		'base/hr/api/Presence_0_1beta.a.php:hr_closed' => '« A presence with a contract or absences can not be deleted while HR is closed »',
		'base/hr/api/WorkingTime_0_1beta.a.php:time_zero' => '« A working time can not be zero »',
		'base/product/api/Product_0_1beta.a.php:missing_content' => '« Missing content »',
		'base/product/api/Product_0_1beta.a.php:missing_quantity' => '« Missing quantity »',
		'base/product/api/Product_0_1beta.a.php:unknown_sign' => '« Unknown sign »',
		'base/product/api/Product_0_1beta.a.php:accept_*' => '« Can not enableStock » ou « Can not disableStock » (accept_enablestock, accept_disablestock), relevé le 06/12 par le motif concaténé',
		'base/structure/api/Configuration_0_1beta.a.php:not_found' => '« Not found »',
		'base/structure/api/Member_0_1beta.a.php:no_access_not_writable' => '« A member without access can only be given access back by an invitation »',
		'base/structure/api/Member_0_1beta.a.php:admin_not_writable' => '« An admin member can only be managed from the web interface »',
		'base/structure/api/Member_0_1beta.a.php:ghost_not_writable' => '« A ghost user can only be managed from the web interface »',
		'base/structure/api/System_0_1beta.a.php:not_found' => '« Not found »',
		'commercialisation/selling/api/CompositionItem_0_1beta.a.php:missing_composition' => '« Missing composition »',
		'commercialisation/selling/api/CompositionItem_0_1beta.a.php:unknown_composition' => '« Unknown composition »',
		'commercialisation/selling/api/Composition_0_1beta.a.php:accept_create_items' => '« Can not add products to this composition »',
		'commercialisation/selling/api/Composition_0_1beta.a.php:missing_product' => '« Missing product »',
		'commercialisation/selling/api/Composition_0_1beta.a.php:unknown_product' => '« Unknown product »',
		'commercialisation/selling/api/Configuration_0_1beta.a.php:not_found' => '« Not found »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_status_confirmed' => '« Can not confirm this invoice »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_status_canceled' => '« Can not cancel this invoice »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_regenerate' => '« Can not regenerate this invoice »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:sale_inconsistency' => '« Sale inconsistency »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_send_email' => '« Can not send this invoice »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_reminder' => '« Can not remind this invoice »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_update_payment' => '« Can not update payments of this invoice »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_never_paid' => '« Can not mark this invoice as never paid »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:no_document' => '« This invoice has no document »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:structure_not_legal' => '« Structure legal information is incomplete »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:missing_customer' => '« Missing customer »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:unknown_customer' => '« Unknown customer »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_invoice' => '« Can not invoice this customer »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:missing_payment' => '« Missing payment »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:unknown_payment' => '« Unknown payment »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_deposit' => '« This payment can not be invoiced as a deposit »',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:accept_generate_deposit' => '« This sale can not carry a deposit invoice »',
		'commercialisation/selling/api/Item_0_1beta.a.php:missing_sale' => '« Missing sale »',
		'commercialisation/selling/api/Item_0_1beta.a.php:unknown_sale' => '« Unknown sale »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:missing_market' => '« Missing market »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:unknown_market' => '« Unknown market »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_not_selling' => '« Market is not selling »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_school' => '« A school can not sell »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_online' => '« This market sells online, no device can take a service »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_limit' => '« Too many devices on this market »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_key_taken' => '« This key is taken by a service with another secret »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_key_returned' => '« This service has been returned, take a new one with a new key »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_not_allowed' => '« Only the person who took this service, or an administrator, can return it »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_pending' => '« The device still has sales to send »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_lost_not_allowed' => '« Only a person who manages the structure can declare a device lost »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:invalid_replace' => '« Name the sale by sale or by sequence, and the methods from and to, as integers » ou « The replacement is not valid »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_wallet' => '« The wallet is a gesture of the cash register, in front of the customer »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_not_owner' => '« This service has been taken by another user »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_returned' => '« This service has been returned, a sale named by its id needs an open one »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_seal' => '« The seal does not match the replacement »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:unknown_sale' => '« Unknown sale »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:payment_method_changed' => '« No payment of this sale has this method, it has been changed »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_closed' => '« This sale is closed »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_target' => '« This method can not replace a payment »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_exists' => '« This sale already has a payment with this method »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_not_updatable' => '« This payment can not be replaced any more »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:replace_sumup' => '« This payment can not be switched to SumUp »',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:market_device_retry' => '« Deadlock, send it again after a pause »',
		'commercialisation/selling/api/MarketSaleItem_0_1beta.a.php:missing_sale' => '« Missing sale »',
		'commercialisation/selling/api/MarketSaleItem_0_1beta.a.php:unknown_sale' => '« Unknown sale »',
		'commercialisation/selling/api/MarketSaleItem_0_1beta.a.php:unknown_parent' => '« Unknown parent item »',
		'commercialisation/selling/api/MarketSaleItem_0_1beta.a.php:not_found' => '« Not found »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:missing_market' => '« Missing market »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:unknown_market' => '« Unknown market »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:market_school' => '« A school can not sell »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:unsealed_key_conflict' => '« This key has been declared with another sale »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:unsealed_limit' => '« Too many declared sales waiting on this market, keep this one on the device »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:unsealed_not_owner' => '« This sale has been declared by another user »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:unsealed_already_resumed' => '« This declared sale has been added to the market »',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:unknown_unsealed' => '« Unknown declared sale »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:missing_market' => '« Missing market »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:unknown_market' => '« Unknown market »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_not_selling' => '« Market is not selling »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_school' => '« A school can not sell »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_device_no_service' => '« No service taken by this device on this market »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_device_unsealed' => '« This service has no secret, take a new one with a secret »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_device_not_owner' => '« This service has been taken by another user »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_device_set_aside_limit' => '« Too many sales set aside, keep this one on the device »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_sale_not_created' => '« Sale not created, send it again »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:unknown_method' => '« Unknown payment method »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:accept_market_discount' => '« Can not discount this sale »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:sale_not_open' => '« This sale is not open »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:market_round_disabled' => '« Rounding is not enabled on this structure »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:accept_market_sale_update' => '« Can not update this sale »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:accept_update_customer' => '« Can not update the customer of this sale »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:missing_customer' => '« Missing customer » ou « This sale has no customer »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:accept_send_ticket' => '« Can not send a ticket for this sale »',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:invalid_requested_at' => '« Missing or invalid requestedAt »',
		'commercialisation/selling/api/Market_0_1beta.a.php:accept_status_confirmed' => '« Can not confirm this market »',
		'commercialisation/selling/api/Market_0_1beta.a.php:accept_status_draft' => '« Can not move this market back to draft »',
		'commercialisation/selling/api/Market_0_1beta.a.php:market_school' => '« A school can not sell »',
		'commercialisation/selling/api/Market_0_1beta.a.php:accept_status_selling' => '« Can not open this market »',
		'commercialisation/selling/api/Market_0_1beta.a.php:market_not_selling' => '« Market is not selling »',
		'commercialisation/selling/api/Market_0_1beta.a.php:invalid_market_devices' => '« marketDevices must be a list of integers »',
		'commercialisation/selling/api/Market_0_1beta.a.php:missing_prices' => '« Missing prices »',
		'commercialisation/selling/api/Market_0_1beta.a.php:unknown_item' => '« Unknown item <id> », relevé le 06/12 par le motif concaténé',
		'commercialisation/selling/api/Sale_0_1beta.a.php:accept_update_customer' => '« Can not update the customer of this sale »',
		'commercialisation/selling/api/Sale_0_1beta.a.php:missing_customer' => '« Missing customer »',
		'commercialisation/selling/api/Sale_0_1beta.a.php:accept_update_payment' => '« Can not update payments of this sale »',
		'commercialisation/selling/api/Sale_0_1beta.a.php:accept_never_paid' => '« Can not mark this sale as never paid »',
		'commercialisation/selling/api/Sale_0_1beta.a.php:no_document' => '« This sale has no such document »',
		'commercialisation/selling/api/Sale_0_1beta.a.php:accept_create_items' => '« Can not add products to this sale »',
		'commercialisation/selling/api/Sale_0_1beta.a.php:accept_status' => '« Can not move this sale to <status> », relevé le 06/12 par le motif concaténé',
		'commercialisation/shop/api/Date_0_1beta.a.php:missing_shop' => '« Missing shop »',
		'commercialisation/shop/api/Date_0_1beta.a.php:unknown_shop' => '« Unknown shop »',
		'commercialisation/shop/api/Date_0_1beta.a.php:source_not_allowed' => '« Only catalog based dates can be created through the API »',
		'commercialisation/shop/api/Date_0_1beta.a.php:accept_update' => '« This date belongs to another structure »',
		'commercialisation/shop/api/Date_0_1beta.a.php:accept_read' => '« Only the structure that holds the shop can list the sales of a date »',
		'commercialisation/shop/api/Department_0_1beta.a.php:missing_shop' => '« Missing shop »',
		'commercialisation/shop/api/Department_0_1beta.a.php:unknown_shop' => '« Unknown shop »',
		'commercialisation/shop/api/Point_0_1beta.a.php:invalid_type' => '« Missing or unknown type »',
		'commercialisation/shop/api/Range_0_1beta.a.php:missing_shop' => '« Missing shop »',
		'commercialisation/shop/api/Range_0_1beta.a.php:unknown_shop' => '« Unknown shop »',
		'commercialisation/shop/api/Shop_0_1beta.a.php:accept_read' => '« This shop belongs to another structure »',
		'commercialisation/shop/api/Shop_0_1beta.a.php:accept_update' => '« This shop belongs to another structure »',
		'main/learning/api/Block_0_1beta.a.php:unknown_lesson' => '« Unknown lesson »',
		'main/learning/api/Block_0_1beta.a.php:unknown_parent' => '« Unknown parent »',
		'main/learning/api/Block_0_1beta.a.php:missing_content' => '« Missing content »',
		'main/learning/api/Course_0_1beta.a.php:not_found' => '« Not found »',
		'main/learning/api/Question_0_1beta.a.php:unknown_lesson' => '« Unknown lesson »',
		'production/aid/api/Aid_0_1beta.a.php:not_found' => '« Not found »',
		'production/planning/api/Reminder_0_1beta.a.php:accept_check' => '« Reminder is already checked »',
		'production/planning/api/Reminder_0_1beta.a.php:accept_uncheck' => '« Reminder is not checked »',
		'production/plant/api/Plant_0_1beta.a.php:missing_content' => '« Missing content »',
		'production/sequence/api/Crop_0_1beta.a.php:missing_sequence' => '« Missing sequence »',
		'production/sequence/api/Crop_0_1beta.a.php:unknown_sequence' => '« Unknown sequence »',
		'production/sequence/api/Flow_0_1beta.a.php:missing_sequence' => '« Missing sequence »',
		'production/sequence/api/Flow_0_1beta.a.php:unknown_sequence' => '« Unknown sequence »',
		'production/sequence/api/Flow_0_1beta.a.php:unknown_crop' => '« Unknown crop »',
		'production/sequence/api/Sequence_0_1beta.a.php:unknown_plant' => '« Unknown plant »',
		'production/sequence/api/Sequence_0_1beta.a.php:missing_plantsList' => '« Missing plantsList », relevé le 06/12 par le motif étendu aux codes en camelCase',
		'production/series/api/Series_0_1beta.a.php:not_found' => '« Bed not found »',
		'production/series/api/Series_0_1beta.a.php:accept_close' => '« Can not close this series »',
		'production/series/api/Series_0_1beta.a.php:accept_open' => '« Can not open this series »',
		'production/series/api/Series_0_1beta.a.php:accept_update' => '« Can not change the beds of a closed series »',
		'production/series/api/Task_0_1beta.a.php:accept_update' => '« Can not update »',
		'production/series/api/Task_0_1beta.a.php:unknown_status' => '« Unknown status »',
		'production/series/api/Task_0_1beta.a.php:unknown_category' => '« Unknown category »',
		'production/series/api/Task_0_1beta.a.php:unknown_series' => '« Unknown series »',
		'production/series/api/Task_0_1beta.a.php:unknown_cultivation' => '« Unknown cultivation »',
		'production/series/api/Task_0_1beta.a.php:missing_*' => '« Missing quantity », « Missing date », « Missing status » ou « Missing category », deux levées, relevé le 06/12 par le motif concaténé',
		'production/series/api/Timesheet_0_1beta.a.php:unknown_distribution' => '« Unknown distribution »',
		'production/series/api/Timesheet_0_1beta.a.php:unknown_task' => '« Unknown task »',
		'production/series/api/Timesheet_0_1beta.a.php:missing_task' => '« Missing task »',
		'production/series/api/Timesheet_0_1beta.a.php:missing_user' => '« Missing user »',
		'production/series/api/Timesheet_0_1beta.a.php:unknown_user' => '« Unknown user »',
		'production/series/api/Timesheet_0_1beta.a.php:missing_*' => '« Missing tasks », « Missing user », « Missing date » ou « Missing time », relevé le 06/12 par le motif concaténé',
		'production/work/api/Tool_0_1beta.a.php:accept_update' => '« Can not update »',
		'production/work/api/Tool_0_1beta.a.php:missing_content' => '« Missing content »',
	];

	/**
	 * Les champs d'écriture sans forme documentée le 25/11, hors des packages du lot L16.
	 */
	const WRITE_SHAPE = [
		'CompositionWrite.catalogs' => 'Liste des catalogues où la composition est proposée, publiée sans type d\'élément : la référence d\'un catalogue n\'y est pas écrite.',
		'MarketWrite.catalogs' => 'Liste des catalogues du marché, publiée sans type d\'élément : la référence d\'un catalogue n\'y est pas écrite.',
		'SaleWrite.catalogs' => 'Liste des catalogues de la vente, publiée sans type d\'élément : la référence d\'un catalogue n\'y est pas écrite.',
		'ToolWrite.routineValue' => 'Objet dont les champs dépendent de la routine de l\'outil, publié sans propriétés : sa forme par routine reste à écrire.',
	];

	/**
	 * Une exception levée sans arguments. Le message comme le code peuvent se construire par
	 * concaténation (`'Missing '.$property`, `'missing_'.$property`), d'un texte ou d'une expression qui
	 * n'a d'autre virgule que celles de ses parenthèses (`var_export($id, TRUE)`) : la première forme
	 * du motif ne lisait qu'un message écrit d'un seul texte et un code en minuscules, et neuf refus en
	 * anglais lui échappaient le 06/12, huit concaténés et `missing_plantsList`. Le second groupe capte
	 * la suite d'un code concaténé.
	 */
	const ROUTE_MESSAGE_PATTERN = "/new \\\\?\\w*ApiException\\(\\s*".self::ROUTE_MESSAGE_TEXT."(?:\\s*\\.\\s*(?:".self::ROUTE_MESSAGE_TEXT."|".self::ROUTE_MESSAGE_EXPRESSION."))*\\s*,\\s*'([a-zA-Z_]+)'((?:\\s*\\.\\s*(?:".self::ROUTE_MESSAGE_TEXT."|".self::ROUTE_MESSAGE_EXPRESSION."))*)\\s*(?:,\\s*\\d+\\s*)?\\)/";
	const ROUTE_MESSAGE_TEXT = "'(?:[^'\\\\]|\\\\.)*'";
	const ROUTE_MESSAGE_EXPRESSION = "[\\$\\w\\\\:>-]+(?:\\([^()]*\\))?";

	public function init() {

		foreach(SentinelLib::getFiles('.a.php') as $file => $path) {
			foreach(self::findRouteMessages(file_get_contents($path)) as $code => $line) {
				$this->addFoundKey('routeMessage', $file, $code, $line);
			}
		}

	}

	/**
	 * Les codes des exceptions levées sans arguments, chacun avec la ligne de sa première levée : un
	 * même code levé deux fois dans un fichier y est un seul cas, qui a un seul message à traduire.
	 *
	 * @return array<string, int>
	 */
	private static function findRouteMessages(string $code): array {

		preg_match_all(self::ROUTE_MESSAGE_PATTERN, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		$found = [];

		foreach($matches as $match) {

			// Un code concaténé se déclare par sa partie écrite : `missing_*`
			$key = $match[1][0].(($match[2][0] ?? '') === '' ? '' : '*');

			$found[$key] ??= substr_count($code, "\n", 0, $match[0][1]) + 1;

		}

		return $found;

	}

	/** @return string[] `Schéma.champ` */
	private static function findWriteShapes(array $spec): array {

		$found = [];

		foreach($spec['components']['schemas'] as $name => $schema) {

			if(str_ends_with($name, 'Write') === FALSE and str_ends_with($name, 'Update') === FALSE) {
				continue;
			}

			foreach($schema['properties'] ?? [] as $property => $propertySchema) {

				$type = $propertySchema['type'] ?? NULL;

				if(
					($type === 'object' and isset($propertySchema['properties']) === FALSE and isset($propertySchema['additionalProperties']) === FALSE) or
					($type === 'array' and ($propertySchema['items'] ?? []) === [])
				) {
					$found[] = $name.'.'.$property;
				}

			}

		}

		sort($found);

		return $found;

	}

	public function testRouteMessage(): void {

		$this->assertDeclared('routeMessage', self::ROUTE_MESSAGE, 'refus d\'une route sans arguments, dont le message sort en anglais par l\'API. Lever le refus de build() qui existe déjà pour le même cas, ou l\'exception avec ses arguments et son entrée Api::<code> dans framework/api/ui/Alert.u.php');

	}

	public function testWriteShape(): void {

		$libModule = new ModuleLib();
		$libModule->load();

		$found = self::findWriteShapes(ApiDocLib::buildOpenApiSpec(ApiDocLib::getDocumentedModules(), $libModule));

		$new = array_diff($found, array_keys(self::WRITE_SHAPE));
		$stale = array_diff(array_keys(self::WRITE_SHAPE), $found);

		$this->assertEquals([], array_values($new), 'champ d\'écriture sans forme documentée, à décrire par ses properties ou ses items dans apiFields() de ui/Dev.o.php : '.implode(', ', $new));
		$this->assertEquals([], array_values($stale), 'champ maintenant décrit, à retirer de WRITE_SHAPE : '.implode(', ', $stale));

	}

	public function testDetectorFindsTheRouteMessage(): void {

		$code = <<<'CODE'
		<?php
		throw new \ApiException('Missing customer', 'missing_customer', 400);
		throw new \ApiException('Not found', 'not_found', 404, []);
		throw new \ResourceApiException($fw);
		throw new \ApiException(
			'Unknown plant',
			'unknown_plant'
		);
		throw new \ApiException('Missing customer again', 'missing_customer', 400);
		throw new \ApiException('Missing '.$property, 'missing_'.$property, 400);
		throw new \ApiException('Unknown item '.var_export($id, TRUE), 'unknown_item', 404);
		throw new \ApiException('There are already '.$cFinancialYear->count().' years open', 'max_open', 412);
		throw new \ApiException('Can not '.$action, 'accept_'.strtolower($action), 412);
		throw new \ApiException('Missing plantsList', 'missing_plantsList', 400);
		throw new \ApiException('Can not '.$action, 'accept_'.$action, 412, []);
		CODE;

		$this->assertEquals([
			'missing_customer' => 2,
			'unknown_plant' => 5,
			'missing_*' => 10,
			'unknown_item' => 11,
			'max_open' => 12,
			'accept_*' => 13,
			'missing_plantsList' => 14,
		], self::findRouteMessages($code));

	}

	public function testDetectorFindsTheWriteShape(): void {

		$spec = ['components' => ['schemas' => [
			'TaskWrite' => ['properties' => [
				'fertilizer' => ['type' => 'object'],
				'treatment' => ['type' => 'object', 'properties' => ['dose' => ['type' => 'number']]],
				'methods' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'catalogs' => ['type' => 'array'],
			]],
			'Task' => ['properties' => ['fertilizer' => ['type' => 'object']]],
		]]];

		$this->assertEquals(['TaskWrite.catalogs', 'TaskWrite.fertilizer'], self::findWriteShapes($spec));

	}

}
?>
