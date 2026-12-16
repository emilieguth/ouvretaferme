<?php
namespace quotation;

/**
 * Le rattachement des produits lit sa cotation par un identifiant venu de la requête : il ne rend
 * que le référentiel de Ouvretaferme et les cotations des groupes que la structure alimente.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=quotation file=SuggestionScope
 */
class SuggestionScopeTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new QuotationModel();
	}

	public function testAQuotationOfAnotherCommunityIsNotRead(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotation = $this->getQuotation();

		$this->assertTrue(
			SuggestionLib::getActiveById($this->eStructure, $eQuotation['id'])->notEmpty(),
			'une cotation du référentiel se lit par son identifiant'
		);

		// Une structure n'alimente jamais sa propre mercuriale : la cotation devient celle d'un groupe étranger.
		Quotation::model()->update($eQuotation, ['community' => $this->eStructure]);

		$this->assertFalse(
			in_array($this->eStructure['id'], SectorLib::getCommunityIds($this->eStructure)),
			'le décor ne rattache pas la structure à elle-même'
		);

		$this->assertTrue(
			SuggestionLib::getActiveById($this->eStructure, $eQuotation['id'])->empty(),
			'la cotation d\'un groupe que la structure n\'alimente pas ne se lit pas'
		);

	}

	/**
	 * Une cotation d'une filière que la structure ne suit pas n'est pas sur son écran de saisie : ses gestes ne la lisent
	 * pas, et le rattachement automatique la lit encore, qui rattache un produit à sa cotation quelle que soit la filière.
	 */
	public function testAQuotationOutsideTheFollowedSectorsIsNotProposed(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotation = $this->getQuotation();

		$this->seedSectorsBase();

		$cSectorOther = SectorLib::getByStructure($this->eStructure)->find(fn(Sector $eSector) => $eSector->is($eQuotation['sector']) === FALSE);

		if($this->assertDecorPresent($cSectorOther->notEmpty(), 'une filière proposée à la structure, autre que celle de la cotation') === FALSE) {
			return;
		}

		$this->assertTrue(SuggestionLib::getProposedById($this->eStructure, $eQuotation['id'])->notEmpty(), 'avant, l\'écran propose la cotation');

		// La structure ne suit qu'une autre filière que celle de la cotation
		SuggestionLib::updateSectors($this->eStructure, ['sector' => [$cSectorOther->first()['id']]]);

		$this->assertFalse(SuggestionLib::getByStructure($this->eStructure)->offsetExists($eQuotation['id']), 'l\'écran de saisie ne propose pas la cotation');
		$this->assertTrue(SuggestionLib::getProposedById($this->eStructure, $eQuotation['id'])->empty(), 'les gestes de l\'écran ne la lisent pas');
		$this->assertTrue(SuggestionLib::getActiveById($this->eStructure, $eQuotation['id'])->notEmpty(), 'le rattachement automatique la lit');

	}

}
?>
