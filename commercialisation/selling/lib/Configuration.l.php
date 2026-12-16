<?php
namespace selling;

class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	/**
	 * Ce que la ferme école et la duplication d'une ferme alignent sur leur source : les taux de TVA
	 * proposés par défaut, qui décrivent le système de la ferme copiée.
	 */
	const PROPERTIES_ALIGN = ['defaultVat', 'defaultVatShipping'];

	/**
	 * Les réglages de la caisse, qu'écrivent la page Réglages de la caisse (`doUpdateMarket`) et l'API
	 * (`PUT sellingConfiguration`) : une seule liste, pour que l'une n'ouvre pas un champ que l'autre ignore.
	 */
	const PROPERTIES_MARKET = ['marketSalePaymentMethod', 'marketSaleClosing', 'marketSaleDefaultDecimal', 'marketReceiptRollSize', 'marketRound', 'marketRoundAuto', 'marketSaleGroup'];

	/**
	 * Ce qui reste au défaut dans une copie : la numérotation, les mentions, la caisse et les
	 * cagnottes appartiennent à la ferme réelle, et un préfixe de facture ou une adresse électronique
	 * la nommerait. Exhaustive avec `PROPERTIES_ALIGN`, comme les listes de
	 * `structure\SchoolLib`, et pour la même raison : rien dans le schéma ne distingue une colonne à
	 * aligner d'une colonne à garder.
	 */
	const PROPERTIES_KEEP = [
		'id', 'structure',
		'documentSales', 'documentInvoices', 'documentCustomers', 'documentCopy', 'documentTarget',
		'documentContacts', 'documentItemDetails',
		'defaultElectronicAddress', 'paymentMode',
		'orderFormDelivery', 'orderFormPaymentCondition', 'orderFormHeader', 'orderFormFooter',
		'deliveryNoteHeader', 'deliveryNoteFooter',
		'invoiceDue', 'invoiceDueDays', 'invoiceDueMonth', 'invoiceSecondReminderDays', 'invoicePrefix',
		'invoicePaymentCondition', 'invoiceHeader', 'invoiceFooter', 'invoiceCollection',
		'invoiceLateFees', 'invoiceDiscount', 'invoiceVatArticle293',
		'marketSaleClosing', 'marketSalePaymentMethod', 'marketSaleDefaultDecimal', 'marketSaleGroup',
		'marketReceiptRollSize', 'marketRound', 'marketRoundAuto',
		'pdfNaturalOrder', 'pdfGrid', 'emailDefaultTime',
		'walletHasAccounts', 'walletCustomerAccountNumber', 'walletGiftVoucherAccountNumber',
		'walletPublic', 'walletShopNegative', 'walletShopAutoCreate', 'walletShopPaymentStatus',
		'walletOnline', 'walletOnlineDefault', 'walletOnlineMin', 'walletOnlineMax',
	];

	/**
	 * Ce qu'écrit « L'export des commandes en PDF ». Les réglages des documents de vente ont leur
	 * propre formulaire, sur la page des documents (`doUpdateDocuments`).
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['pdfGrid', 'pdfNaturalOrder'];
	}

	/**
	 * Chaque structure a sa ligne dès sa création, posée par l'observateur de `createStructure` : les
	 * compteurs de documents, la clôture des ventes de caisse et le changement d'année écrivent sur
	 * une ligne existante, et aucun ne saurait quoi faire d'une ligne absente.
	 */
	public static function createForStructure(\structure\Structure $eStructure): void {

		$eStructure->expects(['legalCountry', 'legalPostcode']);

		$e = new Configuration([
			'structure' => $eStructure,
			'defaultVat' => \product\ProductSetting::getStartVat($eStructure),
			'invoiceCollection' => new ConfigurationUi()->getInvoiceMention('collection'),
			'invoiceLateFees' => new ConfigurationUi()->getInvoiceMention('lateFees'),
			'invoiceDiscount' => new ConfigurationUi()->getInvoiceMention('discount'),
		]);

		parent::create($e);

		self::forget($eStructure);

	}

	public static function update(Configuration $e, array $properties): void {

		parent::update($e, $properties);

		self::forget($e['structure']);

	}

	public static function updateProperty(\structure\Structure $eStructure, string $property, mixed $value): void {

		// Une écriture de masse ne passe pas par build() et le cadriciel rend une valeur qu'il ne sait pas
		// formater par une chaîne vide (`format()`, framework/core/Module.php) : un élément converti en
		// tableau par `getArrayCopy()` donnait `SET marketSalePaymentMethod =`, une requête invalide.
		if(Configuration::model()->check($property, $value) === FALSE) {
			throw new \Exception('Value not accepted for property \''.$property.'\'');
		}

		// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
		Configuration::model()
			->whereStructure($eStructure)
			->update([
				$property => $value
			]);

		self::forget($eStructure);

	}

	// Les taux par défaut des ventes et de la livraison suivent les produits sur la grille de la nouvelle zone
	public static function realignVatZone(\structure\Structure $eStructure, string $vatZoneFrom, ?string $vatZoneTo): void {

		$eConfiguration = $eStructure->conf(Configuration::class);

		self::updateProperty($eStructure, 'defaultVat', \product\ProductSetting::getDefaultVatRealigned($eConfiguration['defaultVat'], $vatZoneFrom, $vatZoneTo));

		// Une livraison au taux inconnu s'écrirait sans taux : elle reprend le calcul sur les articles vendus
		if($eConfiguration['defaultVatShipping'] !== NULL) {

			$defaultVatShipping = \product\ProductSetting::getVatRealignment($vatZoneFrom, $vatZoneTo)[$eConfiguration['defaultVatShipping']] ?? $eConfiguration['defaultVatShipping'];

			self::updateProperty($eStructure, 'defaultVatShipping', ($defaultVatShipping === \product\ProductSetting::VAT_UNKNOWN) ? NULL : $defaultVatShipping);

		}

	}

	/**
	 * L'heure proposée aux campagnes d'e-mailing, construite avec la signature de l'écran des e-mails de la
	 * structure : l'écriture rendue se joue dans la transaction de la signature (`\structure\ConfigurationLib::updateEmail()`).
	 */
	public static function buildEmail(\structure\Structure $eStructure, array $input): \Closure {

		$eConfiguration = $eStructure->conf(Configuration::class);
		$eConfiguration->build(['emailDefaultTime'], $input, new \PropertyList('update'));

		return fn() => self::update($eConfiguration, ['emailDefaultTime']);

	}

	/**
	 * Retire du porte-monnaie les numéros de compte que `$classesKept` ne contient pas, à la
	 * réinitialisation de la comptabilité (`ResetLib::reset()`) : le plan qui les portait est effacé.
	 */
	public static function removeAccountNumbers(\structure\Structure $eStructure, array $classesKept): void {

		$eConfiguration = self::getByStructure($eStructure);

		foreach(['walletCustomerAccountNumber', 'walletGiftVoucherAccountNumber'] as $property) {

			if(
				$eConfiguration[$property] !== NULL and
				in_array($eConfiguration[$property], $classesKept, TRUE) === FALSE
			) {
				self::updateProperty($eStructure, $property, NULL);
			}

		}

	}

	/**
	 * Aligne `PROPERTIES_ALIGN` sur la source, et rend les valeurs changées.
	 */
	public static function alignOnSource(\structure\Structure $eStructureSource, \structure\Structure $eStructure): array {

		$changed = array_map(fn(array $values) => $values[0], self::getAlignDifferences($eStructureSource, $eStructure));

		if($changed !== []) {

			// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
			Configuration::model()
				->whereStructure($eStructure)
				->update($changed);

			self::forget($eStructure);

		}

		return $changed;

	}

	/**
	 * Les écarts de `PROPERTIES_ALIGN` avec la source, dans la forme de
	 * `structure\SchoolLib::checkConfigurationAligned()`, vide quand les deux concordent.
	 */
	public static function checkAlignedOnSource(\structure\Structure $eStructureSource, \structure\Structure $eStructure): array {

		$errors = [];

		foreach(self::getAlignDifferences($eStructureSource, $eStructure) as $property => [$valueSource, $value]) {
			$errors[] = $property.' : source '.var_export($valueSource, TRUE).', ecole '.var_export($value, TRUE);
		}

		return $errors;

	}

	/**
	 * Les propriétés de `PROPERTIES_ALIGN` qui diffèrent de la source, chacune en [valeur de la source,
	 * valeur de la copie].
	 */
	private static function getAlignDifferences(\structure\Structure $eStructureSource, \structure\Structure $eStructure): array {

		$eConfigurationSource = Configuration::model()
			->select(self::PROPERTIES_ALIGN)
			->whereStructure($eStructureSource)
			->get();

		$eConfiguration = Configuration::model()
			->select(self::PROPERTIES_ALIGN)
			->whereStructure($eStructure)
			->get();

		$differences = [];

		foreach(self::PROPERTIES_ALIGN as $property) {

			if($eConfiguration[$property] !== $eConfigurationSource[$property]) {
				$differences[$property] = [$eConfigurationSource[$property], $eConfiguration[$property]];
			}

		}

		return $differences;

	}

	/**
	 * Une structure de démonstration ne garde ni les mentions ni le préfixe ni l'adresse électronique de
	 * la ferme dont elle est copiée.
	 */
	public static function anonymizeDemo(\structure\Structure $eStructure): void {

		// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
		Configuration::model()
			->whereStructure($eStructure)
			->update([
				'invoiceHeader' => NULL,
				'invoiceFooter' => NULL,
				'defaultElectronicAddress' => \structure\DemoLib::getElectronicAddressSiren($eStructure['id']),
				'invoicePrefix' => 'FA-'.\Clock::format('Ymd').'-'.$eStructure['id'].'-',
			]);

		self::forget($eStructure);

	}

	/**
	 * Les compteurs de documents, que la reprise ne fait que monter.
	 */
	public static function getPropertiesCounter(): array {
		return ['documentSales', 'documentCustomers', 'documentInvoices'];
	}

	/*
	 * Les compteurs s'écrivent par leur structure et en tableau, jamais par l'élément : l'incrément se
	 * calcule en base, dans la transaction, pour que deux documents numérotés en même temps ne
	 * reçoivent pas le même numéro, et la valeur se relit ensuite.
	 */

	public static function getNextDocumentSales(\structure\Structure $eStructure): int {

		Configuration::model()->beginTransaction();

			Configuration::model()
				->whereStructure($eStructure)
				->update([
					'documentSales' => new \Sql('documentSales + 1')
				]);

			$newValue = Configuration::model()
				->whereStructure($eStructure)
				->getValue('documentSales');

		Configuration::model()->commit();

		self::forget($eStructure);

		return $newValue;

	}

	public static function getNextDocumentCustomers(\structure\Structure $eStructure): int {

		Configuration::model()->beginTransaction();

			Configuration::model()
				->whereStructure($eStructure)
				->update([
					'documentCustomers' => new \Sql('documentCustomers + 1')
				]);

			$newValue = Configuration::model()
				->whereStructure($eStructure)
				->getValue('documentCustomers');

		Configuration::model()->commit();

		self::forget($eStructure);

		return $newValue;

	}

	public static function getNextDocumentInvoices(\structure\Structure $eStructure): int {

		Configuration::model()->beginTransaction();

			$prefix = rtrim(self::getByStructure($eStructure)['invoicePrefix'], '#');

			$current = Invoice::model()
				->whereStructure($eStructure)
				->where('number REGEXP '.Invoice::model()->format($prefix.'[0-9]+$'))
				->getValue(new \Sql('MAX(document)'));

			Configuration::model()
				->whereStructure($eStructure)
				->update([
					'documentInvoices' => new \Sql('GREATEST(documentInvoices, '.($current ?? 0).') + 1')
				]);

			$newValue = Configuration::model()
				->whereStructure($eStructure)
				->getValue('documentInvoices');

		Configuration::model()->commit();

		self::forget($eStructure);

		return $newValue;

	}

	public static function newYear(): void {

		$year = \Clock::year() - 2000;
		$beforeYear = $year - 1;

		// Toutes les structures dont le préfixe porte l'année qui s'achève, d'une seule écriture.
		Configuration::model()
			->whereInvoicePrefix('LIKE', '%'.$beforeYear.'%')
			->update([
				'invoicePrefix' => new \Sql('REPLACE(invoicePrefix, '.$beforeYear.', '.$year.')'),
				'documentInvoices' => 0
			]);

		self::forgetAll();

	}

}
?>
