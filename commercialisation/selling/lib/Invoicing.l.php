<?php
namespace selling;

class InvoicingLib {

	/**
	 * Prépare les adresses pour le téléchargement du fichier.
	 *
	 * @param Invoice $eInvoice
	 * @param array $input
	 * @return array Les adresses configurées
	 * @throws \FailAction
	 * @throws \RedirectAction
	 */
	public static function prepareElectronicAddresses(Invoice $eInvoice, array $input): array {

			$fw = new \FailWatch();

			// Le panneau ne montre que les adresses qui manquent : une adresse qu'il ne montre pas n'est pas postée, et la construire la viderait
			$properties = $eInvoice->getElectronicAddressesToConfigure();

			// L'adresse que le panneau a préremplie, lue avant que la saisie ne la remplace et après
			// getElectronicAddressesToConfigure(), qui charge le tiers du client dont elle peut venir
			$customerElectronicAddressShown = $eInvoice->getCustomerElectronicAddress();

			$eInvoice->build($properties, $input);

			$fw->validate();

			Invoice::model()->beginTransaction();

				InvoiceLib::update($eInvoice, $properties);

				// L'adresse du client que l'utilisateur a modifiée dans le panneau rejoint toujours sa fiche. Celle qu'il
				// valide sans y toucher n'y va pas : la facture peut porter une adresse que la fiche a corrigée depuis.
				// La saisie se compare telle que postée, l'annuaire pouvant réécrire dans build() une adresse inchangée,
				// mais rognée comme build() la rogne : une espace de trop ne fait pas une adresse modifiée.
				if(
					in_array('customerElectronicAddress', $properties) and
					trim($input['customerElectronicAddress']) !== $customerElectronicAddressShown
				) {

					$eInvoice['customer']['electronicAddress'] = $eInvoice['customerElectronicAddress'];
					CustomerLib::update($eInvoice['customer'], ['electronicAddress']);

				}

				if(
					in_array('structureElectronicAddress', $properties) and
					(bool)($input['default']['structure'] ?? NULL)
				) {

					if($eInvoice['structure']->conf(\structure\Feature::class)['hasPdp']) {
						\invoicing\PlatformLib::setDefaultAddress($eInvoice['structureElectronicAddress']);
					} else {
						ConfigurationLib::updateProperty($eInvoice['structure'], 'defaultElectronicAddress', $eInvoice['structureElectronicAddress']);
					}

				}

			Invoice::model()->commit();

			return $properties;

	}

	/**
	 * L'UBL de la facture, qui part à la plateforme agréée quand son Factur-X ne part pas.
	 *
	 * `$issued` vient de `getIssued()`. Quand le PDF émis porte un Factur-X lisible et qui est bien celui de
	 * la facture, l'UBL dit la facture émise : client, structure, mentions, cadre de facturation, échéance,
	 * déjà payé et net à payer, moyen de paiement, catégories de TVA et périodes sont ceux de son CII, et un
	 * règlement arrivé depuis part par la donnée de paiement (`pdp\InvoiceLib::afterSend()`). L'intégrité du
	 * contenu d'une facture se garde de son émission à la fin de sa conservation (CGI, art. 289).
	 *
	 * Sans Factur-X lisible (PDF édité avant le 2026-10-06, acheteur public servi en PDF simple, CII incomplet
	 * à l'édition, PDF absent ou d'une autre facture), l'UBL part avec les données du jour : c'est le seul cas
	 * où son cadre, son échéance ou son net à payer peuvent différer du PDF émis, une facture réglée depuis
	 * partant alors en cadre B2, son échéance à la date du paiement.
	 */
	public static function generate(Invoice $eInvoice, array $issued): string {

		[$eStructure, $eInvoice] = self::getForElectronicInvoice($eInvoice, [
			'thirdParty' => \thirdParty\ThirdPartyElement::getSelection(),
		]);

		$updateAddresses = FALSE;

		if($eInvoice['customerElectronicAddress'] === NULL) {

			$eInvoice['customerElectronicAddress'] = $eInvoice->getCustomerElectronicAddress();
			$updateAddresses = TRUE;

		}

		if($eInvoice['structureElectronicAddress'] === NULL) {

			$eInvoice['structureElectronicAddress'] = $eInvoice->getStructureElectronicAddress() ?: NULL;

			$updateAddresses = TRUE;

		}

		if($updateAddresses) {
			Invoice::model()->update($eInvoice, $eInvoice->extracts(['customerElectronicAddress', 'structureElectronicAddress']));
		}

		// Une finale d'abonnement ou l'avoir de ses livraisons, émis avec une ligne par taux, gardent cette forme : leur CII
		// ne connait pas les lignes par livraison, et l'UBL doit dire la facture émise
		if(
			$eInvoice->offsetExists('passLines') and
			$issued['reading'] !== [] and
			isset($issued['reading']['lines'][$eInvoice['passLines'][0]['id']]) === FALSE
		) {
			$eInvoice->offsetUnset('passLines');
		}

		// Avec la lecture du CII émis, BG-14 et BG-26 sont les siens : la façon d'émettre n'a plus à se déduire
		$withSalePeriods = ($issued['reading'] === []) ? self::isIssuedWithSalePeriods($eInvoice) : TRUE;

		return new \invoicing\UblBuilderLib($eStructure, $eInvoice, withSalePeriods: $withSalePeriods, issued: $issued['reading'])->build();

	}

	/**
	 * Le PDF émis de la facture et ce que son Factur-X dit d'elle (`CiiReadLib::readIssued()`), lus une fois
	 * pour `generate()` et `getFacturx()` : `['pdf' => ?string, 'reading' => array]`.
	 *
	 * Le CII lu doit être celui de cette facture : son numéro, sa date, son type, son total TTC et sa TVA, tels
	 * que `CiiBuilderLib` les écrit, sont figés en colonne dès l'émission. Un PDF qui n'est pas lisible, qui
	 * ne porte pas de Factur-X complet ou qui porte celui d'une autre facture ne nourrit ni le document envoyé
	 * ni l'UBL : `['pdf' => NULL, 'reading' => []]`.
	 */
	public static function getIssued(Invoice $eInvoice): array {

		$eInvoice = InvoiceLib::getById($eInvoice['id'], ['content', 'number', 'date', 'profile', 'priceExcludingVat', 'priceIncludingVat', 'vat']);

		if($eInvoice['content']->empty()) {
			return ['pdf' => NULL, 'reading' => []];
		}

		try {

			$pdf = PdfLib::getContentByInvoice($eInvoice);
			$xml = ($pdf === NULL or $pdf === '') ? NULL : \invoicing\FacturxLib::read($pdf);

		} catch(\Throwable $e) {
			trigger_error('Factur-X not read for invoice #'.$eInvoice['id'].': '.$e->getMessage());
			return ['pdf' => NULL, 'reading' => []];
		}

		$reading = ($xml === NULL) ? [] : \invoicing\CiiReadLib::readIssued($xml);

		if($reading === [] or self::isReadingOf($eInvoice, $reading) === FALSE) {
			return ['pdf' => NULL, 'reading' => []];
		}

		return ['pdf' => $pdf, 'reading' => $reading];

	}

	/**
	 * BT-1, BT-2, BT-3, BT-112 et BT-110 comparés à ce que le CII écrit pour la facture : la date au format
	 * Y-m-d que `CiiReadLib` rend, le type par `UblBuilderLib::getDocumentTypeCode()`, les montants en valeur
	 * absolue sur un avoir (`UblBuilderLib::getSigned()`), au centime que le CII écrit.
	 */
	private static function isReadingOf(Invoice $eInvoice, array $reading): bool {

		$isCreditNote = $eInvoice->isCreditNote();

		$equals = fn(?float $read, float $amount) => ($read !== NULL and abs($read - \invoicing\UblBuilderLib::getSigned($isCreditNote, $amount)) < 0.005);

		return (
			$reading['number'] === $eInvoice['number'] and
			$reading['date'] === $eInvoice['date'] and
			$reading['typeCode'] === \invoicing\UblBuilderLib::getDocumentTypeCode($isCreditNote, $eInvoice->isDeposit()) and
			$equals($reading['total'], $eInvoice['priceIncludingVat']) and
			$equals($reading['vat'], $eInvoice['vat'])
		);

	}

	/**
	 * Si la facture a été émise avec les périodes d'abonnement de ses ventes en BG-14 et BG-26
	 * (`UblBuilderLib::getSalePeriods()`). Le contenu d'une facture émise ne change plus sous son numéro
	 * (décidé le 2026-11-30) : celle qui a été éditée avant porte le jour de la vente, et l'UBL qui part à
	 * la place de son Factur-X le porte aussi.
	 *
	 * Quand son PDF porte un Factur-X lisible, `generate()` lit BG-14 et BG-26 dans son CII. Sans lui, c'est
	 * sa date d'édition contre la mise en production : chaque édition refait le PDF et repose cette date
	 * (`InvoiceLib::generate()`), qui situe donc le PDF du moment avant ou après elle.
	 */
	public static function isIssuedWithSalePeriods(Invoice $eInvoice): bool {

		$eInvoice->expects(['content', 'createdAt', 'cSale']);

		// Pas encore éditée, elle le sera avec ses périodes
		if($eInvoice['content']->empty()) {
			return TRUE;
		}

		// Sans période d'abonnement, les deux éditions donnent la même facture
		if(\invoicing\UblBuilderLib::getSalePeriods($eInvoice) === []) {
			return TRUE;
		}

		return ($eInvoice['createdAt'] >= \invoicing\InvoicingSetting::SALE_PERIODS_SINCE);

	}

	public static function buildFacturx(Invoice $eInvoice, ?string $pdf): ?string {

		if($pdf === NULL) {
			return NULL;
		}

		[$eStructure, $eInvoice] = self::getForElectronicInvoice($eInvoice);

		// Un acheteur public dépose la facture sur Chorus Pro, qui contrôle le XML d'un Factur-X par ses
		// propres règles de dépôt (cadre, SIRET, moyen de paiement), contraires à celles de la réforme,
		// et le rejette (facture 38103, le 19/10/2026), alors qu'il accepte un PDF simple.
		if(\invoicing\ElectronicAddressLib::isPublic($eInvoice->getDocumentCustomerElectronicAddress())) {
			return $pdf;
		}

		try {

			$builder = new \invoicing\CiiBuilderLib($eStructure, $eInvoice);

			if($builder->isComplete() === FALSE) {
				return $pdf;
			}

			return \invoicing\FacturxLib::embed($pdf, $builder->build(), $eInvoice['number'], $eStructure['legalName']);

		} catch(\Throwable $e) {
			trigger_error('Factur-X not generated for invoice #'.$eInvoice['id'].': '.$e->getMessage());
			return $pdf;
		}

	}

	/**
	 * Le Factur-X émis pour la facture (`getIssued()`), s'il peut partir à la plateforme agréée à la place de
	 * l'UBL. Il part tel qu'il a été émis, puisque le contenu d'une facture émise ne change plus sous son
	 * numéro (décidé le 2026-11-30).
	 *
	 * Les adresses électroniques (BT-34, BT-49) se configurent encore après l'édition, sans réécrire le PDF :
	 * il ne part que si celles de son XML sont celles que la facture porte au moment de l'envoi, une fois
	 * figées par `generate()`. Sinon, l'UBL part seul.
	 */
	public static function getFacturx(Invoice $eInvoice, array $issued): ?string {

		if($issued['pdf'] === NULL) {
			return NULL;
		}

		$eInvoice = InvoiceLib::getById($eInvoice['id'], [
			'structure', 'structureElectronicAddress', 'customerElectronicAddress',
			'customer' => ['electronicAddress'],
		]);

		if(
			$issued['reading']['seller']['electronicAddress'] !== $eInvoice->getDocumentStructureElectronicAddress() or
			$issued['reading']['buyer']['electronicAddress'] !== $eInvoice->getDocumentCustomerElectronicAddress()
		) {
			return NULL;
		}

		return $issued['pdf'];

	}

	/**
	 * La facture et sa structure, telles que les deux XML les lisent. La finale d'un abonnement porte en plus
	 * `passLines`, ses lignes par produit et par livraison (`\pass\PassLib::getInvoiceLines()`), qui remplacent dans le
	 * XML la ligne par taux de sa vente, et l'avoir de ses livraisons celles qu'il retire
	 * (`\pass\PassLib::getCreditNoteLines()`). Chaque édition repose `createdAt` : c'est l'instant de l'émission dès que la
	 * facture a son PDF.
	 */
	private static function getForElectronicInvoice(Invoice $eInvoice, array $customerSelection = []): array {

		$eStructure = \structure\StructureLib::getById($eInvoice['structure']['id'], \structure\Structure::getSelection() + ['legalCountry' => ['id', 'code']]);

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id'], InvoiceElement::getSelection() + [
			'customer' => CustomerElement::getSelection() + [
				'invoiceCountry' => \user\CountryElement::getSelection(),
				'deliveryCountry' => \user\CountryElement::getSelection(),
			] + $customerSelection,
			'cPayment' => \payment\PaymentTransactionLib::delegateByInvoice(),
		]);

		$eInvoice['cSale'] = \selling\SaleLib::getByIds($eInvoice['sales'], SaleElement::getSelection() + [
			'cItem' => \selling\Item::model()
				->select(\selling\Item::getSelection())
				->whereIngredientOf(NULL)
				->delegateCollection('sale')
		]);

		if($eInvoice->isPassFinal()) {
			$eInvoice['passLines'] = \pass\PassLib::getInvoiceLines($eInvoice['cSale']->first(), $eInvoice['content']->empty() ? NULL : $eInvoice['createdAt']);
		} else if($eInvoice->isPassCreditNote()) {
			$eInvoice['passLines'] = \pass\PassLib::getCreditNoteLines($eInvoice['cSale']->first());
		}

		return [$eStructure, $eInvoice];

	}

	// Synchro des factures en attente
	public static function checkInvoices(\Collection $cInvoice): void {

		foreach($cInvoice as $eInvoice) {

			if($eInvoice['invoicing']->empty()) {
				continue;
			}

			$eInvoicing = $eInvoice['invoicing?']($eInvoice);

			if($eInvoicing['status'] === \invoicing\Invoicing::WAITING) {

				\invoicing\PlatformLib::synchronizeInvoicing($eInvoicing);

				$eInvoice['invoicing'] = \invoicing\InvoicingLib::getById($eInvoicing, \invoicing\Invoicing::getMinimumSelection());

			}

		}

	}

}
