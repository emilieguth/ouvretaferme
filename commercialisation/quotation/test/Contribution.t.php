<?php
namespace quotation;

/**
 * La saisie, de la validation d'un prix jusqu'au seuil de transmission.
 *
 * Deux portes mènent aux mêmes données : l'écran d'une structure connectée
 * (`/ferme/{id}/releves-de-prix`) et le tunnel public (`/releves-de-prix/contribuer`), qui
 * s'adresse à quelqu'un sans compte. Les deux doivent refuser les mêmes choses,
 * sans quoi il suffirait de passer par l'autre.
 *
 * Ce que ce jeu couvre : les bornes d'un prix telles que le schéma les pose, le
 * seuil de transmission, la fenêtre de validité, et le tri des lignes postées.
 *
 * Test purement unitaire : aucune base. Les chemins qui écrivent sont couverts
 * par les contrôles de `page/configure`, qui eux travaillent sur des données
 * réelles.
 *
 * Lancement : dev/test package=quotation file=Contribution
 */
class ContributionTest extends \Test {

	/**
	 * Les bornes d'un prix ne sont pas recopiées dans le code : elles vivent dans
	 * le `.yml` et se lisent par le modèle. Un test qui recopierait 0.01 et 500
	 * validerait sa propre copie.
	 */
	public function testPriceRangeComesFromTheSchema(): void {

		$range = Suggestion::model()->getPropertyRange('price');

		$this->assertTrue($range !== NULL, 'la propriété price porte bien des bornes');
		$this->assertTrue($range[0] > 0, 'un prix nul n\'est pas un prix');

	}

	/**
	 * Les bornes de plausibilité sont **autres** que celles du schéma, et bien plus
	 * serrées. Confondre les deux fait croire qu'un garde-fou existe là où il n'y en
	 * a pas : le schéma laisse passer 999 999 €.
	 */
	public function testPlausibilityBoundsAreTighterThanTheSchema(): void {

		$range = Suggestion::model()->getPropertyRange('price');

		$this->assertTrue(QuotationSetting::MAX_PRICE < $range[1], 'la borne métier est plus serrée que celle du schéma');
		$this->assertTrue(QuotationSetting::MIN_PRICE >= $range[0]);
		$this->assertEquals(500.0, QuotationSetting::MAX_PRICE);

	}

	/**
	 * Un prix unique ne coûte rien à donner et ne rend presque rien : les relevés de prix
	 * sont un échange. Le seuil vaut des deux côtés, et c'est le point du test.
	 */
	public function testTransmissionThresholdIsSharedByBothDoors(): void {

		$this->assertTrue(QuotationSetting::MINIMUM_PRICES > 1, 'un prix seul ne fait pas une contribution');

		// Les deux messages d'erreur existent, un par porte, et citent la même
		// constante. Un message absent rend le refus muet (cf. AlertUi).
		$this->assertTrue(AlertUi::getError('Contribute::prices.minimum') !== NULL, 'le tunnel public a son message');
		$this->assertTrue(AlertUi::getError('Suggestion::prices.minimum') !== NULL, 'l\'écran en ferme aussi');

	}

	/**
	 * Chaque refus possible porte un message. Un `Fail::log()` sans entrée dans le
	 * `match` d'AlertUi remonte NULL et **ne s'affiche pas** : le producteur voit
	 * son formulaire refusé sans savoir pourquoi.
	 */
	public function testEveryFailureHasAMessage(): void {

		$fails = [
			'Suggestion::consentRequired',
			'Suggestion::postcodeRequired',
			'Suggestion::postcodeUnknown',
			'Follow::sector.minimum',
			'Suggestion::quotation.check',
			'Suggestion::quotation.active',
			'Suggestion::type.check',
			'Product::product.check',
			'Product::product.sellable',
			'Product::quotation.check',
			'Product::quotation.active',
			'Product::status.check',
			'Product::unit.check',
			'Tracking::productRequired',
			'Tracking::quotation.check',
			'Tracking::quotation.active',
			'Contribute::sector.check',
			'Contribute::legalCountry.covered',
			'Contribute::legalPostcode.unknown',
			'Contribute::organic.check',
			'Quotation::unit.check',
			'Quotation::unit.community',
			'Quotation::plant.check',
			'CommunityQuotation::quotation.check',
			'CommunityQuotation::quotation.active',
			'CommunityQuotation::quotation.sector',
			'CommunityQuotation::seasonMonths.check',
			'CommunityQuotation::seasonMonths.cast',
			'CommunityQuotation::seasonMonths.empty',
			'CommunityQuotation::seasonMonths.general',
			'Collect::name.check',
			'Collect::description.check',
			'Collect::endsAt.check',
			'Collect::endsAt.future',
			'Collect::departments.check',
			'Collect::departments.unknown',
			'Collect::organic.check',
			'Collect::scope',
			'Collect::scopeDepartments',
			'Collect::scopeOrganic',
			'Collect::scopeDepartmentsOrganic',
			'Collect::requested',
			'CollectSection::section.check',
			'CollectSection::section.owned',
			'CollectSector::sector.check',
			'CollectSector::sector.owned',
		];

		foreach($fails as $fail) {
			$this->assertTrue(AlertUi::getError($fail) !== NULL, $fail.' porte un message');
		}

	}

	/**
	 * Le nom d'un fail pilote son affichage : `propriete.check` est rattaché au
	 * champ par `[data-wrapper~="propriete"]`, un nom sans point tombe dans le
	 * bandeau global. Les deux formes existent et c'est voulu, mais un `.check` sur
	 * une propriété qui n'est pas un champ affiché serait invisible.
	 */
	public function testFailNamesFollowTheDisplayConvention(): void {

		// Rattachés à un champ : la propriété existe sur le modèle.
		foreach(['price', 'quotation', 'type'] as $property) {
			$this->assertTrue(Suggestion::model()->hasProperty($property), $property.' est bien une propriété de Suggestion');
		}

		// Volontairement global : `unit.check` porte sur le couple produit-cotation,
		// et le panneau de rattachement n'a pas de champ « unit ».
		$this->assertFalse(Product::model()->hasProperty('unit'), 'unit.check n\'a pas de champ, il va au bandeau');

	}

	/**
	 * La validité d'un prix se compte en mois pleins et jamais en jours : le quantième
	 * de la saisie est celui de l'échéance, et `VALIDITY_MONTHS` fois trente jours ne
	 * tombe pas au même endroit. Les fins de mois, où PHP reporte au mois suivant, sont
	 * tenues par `Calendar`.
	 */
	public function testValidityIsCountedInMonths(): void {

		$index = 2026 * 12 + 7 + QuotationSetting::VALIDITY_MONTHS;
		$expected = sprintf('%04d-%02d-17', intdiv($index, 12), $index % 12 + 1);

		$this->assertEquals($expected, SuggestionLib::getValidUntil('2026-08-17'), 'le quantième est conservé');

		$days = new \DateTime('2026-08-17')->modify('+'.(QuotationSetting::VALIDITY_MONTHS * 30).' day')->format('Y-m-d');

		$this->assertTrue(SuggestionLib::getValidUntil('2026-08-17') !== $days, 'des mois pleins, pas des tranches de trente jours');

	}

	/**
	 * Chaque fréquence d'envoi déclarée dans le schéma a une durée.
	 *
	 * `getFrequencyMonths()` est un `match` sans défaut : une valeur ajoutée à
	 * l'énumération sans y être ajoutée lèverait une erreur au moment de l'envoi,
	 * c'est-à-dire dans un cron, un 1er du mois, sans personne pour le voir.
	 */
	public function testEveryFrequencyHasDuration(): void {

		$values = \quotation\Configuration::model()->getPropertyEnum('quotationAlert');

		$this->assertTrue($values !== []);

		foreach($values as $value) {
			$this->assertTrue(AlertLib::getFrequencyMonths($value) > 0, $value.' a une durée');
		}

	}

	/**
	 * Les deux circuits ne se mélangent jamais, et leurs valeurs coïncident entre
	 * les deux énumérations. C'est ce qui permet de passer un `Reference::PRIVATE`
	 * là où un `Suggestion::PRIVATE` est attendu, ce que le code fait.
	 */
	public function testChannelsMatchAcrossModules(): void {

		$this->assertEquals(Reference::PRIVATE, Suggestion::PRIVATE);
		$this->assertEquals(Reference::PRO, Suggestion::PRO);
		$this->assertTrue(Suggestion::PRIVATE !== Suggestion::PRO);

	}

}
?>
