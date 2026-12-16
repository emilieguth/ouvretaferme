<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Un groupe qui a désactivé toutes les filières de Ouvretaferme et n'en a créé aucune.
 *
 * Le cas tient en six clics, et le contrat le rend possible : rien n'oblige un groupe à
 * garder une filière. Avant ce test, l'onglet Cotations proposait alors un formulaire
 * d'ajout dont la liste des filières était vide et le bouton actif (relevé en navigateur
 * le 13/09/2026 sur le 5984). Trois choses sont vérifiées :
 *
 *   - l'écran remplace le bouton d'ajout par un état vide qui renvoie à l'onglet Filières ;
 *   - quand il reste des filières actives, le formulaire ne propose qu'elles ;
 *   - l'action refuse une cotation sans filière valide. Ce refus n'est pas écrit pour ce
 *     cas : il vient de `Quotation::build()` (`module/Quotation.e.php`, étape `owned` sur
 *     `sector`), qui ne reconnaît que les filières actives du groupe. Le test le fixe pour
 *     que l'état vide ne soit jamais la seule barrière.
 *
 * Le décor est écrit dans une transaction annulée à la fin de chaque méthode, sur un
 * identifiant de groupe qui n'existe pas en base : les exclusions d'un vrai groupe de dev ne
 * sont jamais touchées. Les six filières de Ouvretaferme s'y posent quand la base ne les porte
 * pas (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=CommunitySector
 */
class CommunitySectorTest extends \Test {

	use QuotationBaseFixture;

	const COMMUNITY = 999701;

	public function setUp(): void {

		Quotation::model()->beginTransaction();

		$this->seedSectorsBase();

	}

	public function tearDown(): void {
		Quotation::model()->rollBack();
	}

	private function getStructureCommunity(): \structure\Structure {
		return new \structure\Structure(['id' => self::COMMUNITY]);
	}

	/**
	 * Désactive les six filières de Ouvretaferme par le geste de l'écran, et rend le
	 * nombre de filières que le groupe voit ensuite, désactivées comprises.
	 */
	private function disableAll(): int {

		$eStructureCommunity = $this->getStructureCommunity();

		foreach(SectorLib::getByCommunity($eStructureCommunity) as $eSector) {
			SectorLib::disable($eStructureCommunity, $eSector);
		}

		return SectorLib::getByCommunity($eStructureCommunity, withDisabled: TRUE)->count();

	}

	public function testQuotationFormGivesWayToAnEmptyState(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertTrue(str_contains(new CommunityUi()->getQuotationsCreate($eStructureCommunity, SectorLib::getByCommunity($eStructureCommunity)->first()), 'community:createQuotation'), 'avec ses filières, le groupe a le bouton d\'ajout');

		$this->assertEquals(6, $this->disableAll(), 'les six filières de Ouvretaferme restent listées, désactivées');
		$this->assertEquals(0, SectorLib::getByCommunity($eStructureCommunity)->count(), 'aucune n\'est plus active');

		// Sans filière active, la page n'en choisit aucune et passe une filière vide.
		$this->assertEquals('', new CommunityUi()->getQuotationsCreate($eStructureCommunity, new Sector()), 'plus de bouton d\'ajout');

		$after = new CommunityUi()->getQuotations($eStructureCommunity, new \Collection(), SectorLib::getByCommunity($eStructureCommunity));

		// Les onglets des relevés sont des routes depuis le lot entree : le bouton est un lien vers celle
		// des filières, et non plus un `Lime.Tab.select()` dans l'écran.
		$this->assertTrue(str_contains($after, 'href="'.CommunityUi::urlTab($eStructureCommunity, 'sectors').'"'), 'un état vide à sa place, qui mène à l\'onglet Filières');

	}

	/**
	 * Le formulaire ne propose que les filières actives, lues comme la page les lit : une seule
	 * lecture `withDisabled` pour l'onglet Filières, puis `SectorLib::getEnabled()` pour le
	 * formulaire. Sans ce filtre, la liste proposerait une filière que `build()` refuse ensuite.
	 */
	public function testQuotationFormOffersOnlyEnabledSectors(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$eSectorDisabled = SectorLib::getByCommunity($eStructureCommunity)->first();
		SectorLib::disable($eStructureCommunity, $eSectorDisabled);

		$cSector = SectorLib::getByCommunity($eStructureCommunity, withDisabled: TRUE);

		// Le témoin : la lecture passée au filtre porte bien la filière désactivée. Sans elle,
		// le filtre n'aurait rien à retirer et le test passerait aussi sans lui.
		$this->assertTrue($cSector->offsetExists($eSectorDisabled['id']), 'la lecture de l\'onglet Filières garde la filière désactivée');
		$this->assertTrue($cSector[$eSectorDisabled['id']]['disabled'], 'et la marque désactivée');

		$cSectorEnabled = SectorLib::getEnabled($cSector);

		$this->assertEquals(
			array_values(array_diff($cSector->getIds(), [$eSectorDisabled['id']])),
			array_values($cSectorEnabled->getIds()),
			'la liste des filières du formulaire est celle des actives, dans le même ordre'
		);

		$html = new CommunityUi()->createQuotation($eStructureCommunity, CommunityLib::getUnits(), $cSectorEnabled, new Sector())->body;

		$this->assertTrue(str_contains($html, 'name="sector"'), 'et le formulaire la poste');

	}

	public function testQuotationWithoutValidSectorIsRefused(): void {

		$eUnit = CommunityLib::getUnits()->first();
		// Par le Lib et non par le modèle : `Sector` refuse tout autre chemin de lecture des filières.
		$sectorId = SectorLib::getByCommunity($this->getStructureCommunity())->first()['id'];

		// Le témoin : la même entrée passe tant que la filière est active. Sans lui, un refus
		// venu d'ailleurs (l'unité, le nom) ferait passer les deux cas qui suivent.
		$fw = new \FailWatch();

		CommunityLib::createQuotation($this->getStructureCommunity(), [
			'name' => 'zzTest filière active',
			'unit' => $eUnit['id'],
			'sector' => $sectorId,
		]);

		$this->assertTrue($fw->ok(), 'une filière active est acceptée');

		$this->disableAll();

		$input = [
			'name' => 'zzTest filière désactivée',
			'unit' => $eUnit['id'],
		];

		foreach([
			'une filière désactivée' => [$input + ['sector' => $sectorId], 'Quotation::sector.owned'],
			'aucune filière' => [$input + ['sector' => ''], 'Quotation::sector.check'],
		] as $case => [$post, $fail]) {

			$fw = new \FailWatch();

			try {
				CommunityLib::createQuotation($this->getStructureCommunity(), $post);
			} catch(\FailAction) {
			}

			$this->assertTrue($fw->has($fail), $case.' est refusée par '.$fail);

		}

		$this->assertEquals(0, Quotation::model()->whereCommunity($this->getStructureCommunity())->whereName($input['name'])->count(), 'et aucune cotation n\'est écrite');

	}

}
?>
