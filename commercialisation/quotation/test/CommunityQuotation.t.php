<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * L'interrupteur d'une cotation dans l'onglet Cotations d'un réseau (`CommunityLib::updateExclusion()`).
 *
 * Ce qui est tenu ici :
 *
 *   - un réseau masque une cotation générale ou l'une des siennes, jamais celle d'un autre réseau ;
 *   - une cotation d'une filière désactivée ne se masque ni ne se rend : l'interrupteur est grisé
 *     à l'écran, et le POST se rejoue (`CommunityQuotation::acceptActivate()` pour le retour) ;
 *   - deux masquages de la même cotation n'écrivent qu'une ligne ;
 *   - le compte d'une filière (`SectorLib::countQuotations()`) garde une cotation du réseau
 *     masquée, rangée dans une filière générale, et perd une cotation générale masquée.
 *   - le compte de l'onglet Cotations (`SectorLib::countActiveQuotations()`) suit l'interrupteur :
 *     il perd toute cotation masquée, celle du réseau comprise, et le catalogue borné à une
 *     filière (`CommunityLib::getCatalog()`) ne rend qu'elle ;
 *   - les relevés du réseau (`ReferenceLib::getByCommunity()`) perdent toutes les cotations
 *     masquées, y compris deux voisines dans l'ordre d'affichage.
 *
 * Les filières de Ouvretaferme et les cotations générales que le test lit, deux dans la première
 * filière générale et trois de saison, se posent quand la base ne les porte pas
 * (`QuotationBaseFixture`). Le reste est monté ici, sur un réseau qui n'existe pas en base, dans la
 * transaction de `TransactionTest`, annulée à la fin de chaque méthode.
 *
 * Lancement : dev/test package=quotation file=CommunityQuotation
 */
class CommunityQuotationTest extends \dev\TransactionTest {

	use QuotationBaseFixture;

	const COMMUNITY = 999521;

	const COMMUNITY_OTHER = 999522;

	protected function getTransactionModel(): \ModuleModel {
		return Quotation::model();
	}

	private function getStructureCommunity(int $id = self::COMMUNITY): \structure\Structure {
		return new \structure\Structure(['id' => $id]);
	}

	/**
	 * La première filière générale, et une cotation générale active qui y est rangée. La filière en
	 * porte deux, que `testDisabledSectorLocksBothWays()` lit.
	 */
	private function getGeneral(): array {

		$this->seedSectorsBase();

		$eSector = SectorLib::getByCommunity($this->getStructureCommunity())->find(fn(Sector $eSector) => $eSector['community']->empty())->first();

		$this->getQuotationsBaseActive(2, sector: $eSector['sector']);

		$eQuotation = CommunityLib::getCatalog($this->getStructureCommunity())
			->find(fn(Quotation $eQuotation) => ($eQuotation['community']->empty() and $eQuotation['sector']->is($eSector)))
			->first();

		if($eQuotation === NULL) {
			$this->assertFail('la filière '.$eSector['id'].' ne porte aucune cotation générale active');
			return [];
		}

		return [$eSector, $eQuotation];

	}

	/**
	 * Une cotation du réseau, rangée dans la filière donnée, par le geste de l'onglet.
	 */
	private function createNetworkQuotation(int $community, Sector $eSector, string $name): Quotation {

		CommunityLib::createQuotation($this->getStructureCommunity($community), [
			'name' => $name,
			'unit' => CommunityLib::getUnits()->first()['id'],
			'sector' => $eSector['id'],
		]);

		return Quotation::model()
			->select(['id', 'community', 'sector'])
			->whereCommunity($this->getStructureCommunity($community))
			->whereName($name)
			->get();

	}

	private function update(Quotation $eQuotation, bool $active): \FailWatch {

		$fw = new \FailWatch();

		try {
			CommunityLib::updateExclusion($this->getStructureCommunity(), ['quotation' => $eQuotation['id']], $active);
		} catch(\FailAction) {
		}

		return $fw;

	}

	private function isExcluded(Quotation $eQuotation): bool {
		return array_key_exists($eQuotation['id'], CommunityLib::getExclusions($this->getStructureCommunity()));
	}

	public function testGeneralAndNetworkQuotationsHide(): void {

		$general = $this->getGeneral();

		if($general === []) {
			return;
		}

		[$eSector, $eQuotationGeneral] = $general;

		$eQuotationNetwork = $this->createNetworkQuotation(self::COMMUNITY, $eSector, 'zzTest masquage réseau');

		$this->assertTrue($this->update($eQuotationGeneral, FALSE)->ok(), 'une cotation générale se masque');
		$this->assertTrue($this->update($eQuotationNetwork, FALSE)->ok(), 'une cotation du réseau aussi');
		$this->assertEquals([TRUE, TRUE], [$this->isExcluded($eQuotationGeneral), $this->isExcluded($eQuotationNetwork)], 'les deux sont masquées');

		$this->assertTrue($this->update($eQuotationGeneral, TRUE)->ok(), 'et se rendent');
		$this->assertFalse($this->isExcluded($eQuotationGeneral), 'la cotation générale n\'est plus masquée');

	}

	public function testForeignQuotationIsRefused(): void {

		$general = $this->getGeneral();

		if($general === []) {
			return;
		}

		$eQuotationForeign = $this->createNetworkQuotation(self::COMMUNITY_OTHER, $general[0], 'zzTest masquage autre réseau');

		$this->assertTrue($eQuotationForeign->notEmpty(), 'le témoin : la cotation de l\'autre réseau existe');
		$this->assertTrue($this->update($eQuotationForeign, FALSE)->has('CommunityQuotation::quotation.active'), 'la cotation d\'un autre réseau est refusée');
		$this->assertFalse($this->isExcluded($eQuotationForeign), 'et rien n\'est écrit');

	}

	public function testDisabledSectorLocksBothWays(): void {

		$general = $this->getGeneral();

		if($general === []) {
			return;
		}

		[$eSector, $eQuotationGeneral] = $general;

		$eQuotationHidden = CommunityLib::getCatalog($this->getStructureCommunity())
			->find(fn(Quotation $eQuotation) => ($eQuotation['community']->empty() and $eQuotation['sector']->is($eSector) and $eQuotation->is($eQuotationGeneral) === FALSE))
			->first();

		if($eQuotationHidden === NULL) {
			$this->assertFail('la filière '.$eSector['id'].' ne porte pas deux cotations générales actives');
			return;
		}

		$this->assertTrue($this->update($eQuotationHidden, FALSE)->ok(), 'une cotation masquée avant la désactivation');

		SectorLib::disable($this->getStructureCommunity(), $eSector);

		$this->assertTrue($this->update($eQuotationGeneral, FALSE)->has('CommunityQuotation::quotation.sector'), 'filière désactivée : le masquage est refusé');
		$this->assertFalse($this->isExcluded($eQuotationGeneral), 'et rien n\'est écrit');

		$this->assertTrue($this->update($eQuotationHidden, TRUE)->has('CommunityQuotation::quotation.sector'), 'filière désactivée : le retour est refusé');
		$this->assertTrue($this->isExcluded($eQuotationHidden), 'et la cotation reste masquée');

		SectorLib::enable($this->getStructureCommunity(), $eSector);

		$this->assertTrue($this->update($eQuotationHidden, TRUE)->ok(), 'le témoin : filière réactivée, le retour passe');

	}

	public function testHidingTwiceWritesOneLine(): void {

		$general = $this->getGeneral();

		if($general === []) {
			return;
		}

		$eQuotationGeneral = $general[1];

		$this->assertTrue($this->update($eQuotationGeneral, FALSE)->ok(), 'premier masquage');
		$this->assertTrue($this->update($eQuotationGeneral, FALSE)->ok(), 'le second ne lève rien');

		$this->assertEquals(1, CommunityQuotation::model()->whereCommunity($this->getStructureCommunity())->whereQuotation($eQuotationGeneral['id'])->count(), 'une seule ligne');

	}

	/**
	 * La forme du réseau 149 : une cotation à lui rangée dans Légumes, filière générale. Masquée,
	 * elle reste proposée à ses fermes et reste comptée ; une générale masquée sort du compte.
	 */
	public function testSectorCountKeepsHiddenNetworkQuotations(): void {

		$general = $this->getGeneral();

		if($general === []) {
			return;
		}

		[$eSector, $eQuotationGeneral] = $general;

		$eQuotationNetwork = $this->createNetworkQuotation(self::COMMUNITY, $eSector, 'zzTest compte réseau');

		$count = fn() => SectorLib::countQuotations($this->getStructureCommunity(), new \Collection([$eSector['id'] => $eSector]))[$eSector['id']];

		$before = $count();

		$this->update($eQuotationNetwork, FALSE);

		$this->assertEquals($before, $count(), 'la cotation du réseau masquée reste comptée');

		$this->update($eQuotationGeneral, FALSE);

		$this->assertEquals($before - 1, $count(), 'la cotation générale masquée sort du compte');

	}

	/**
	 * Le compte posé à côté de chaque filière dans l'onglet Cotations est celui des interrupteurs
	 * allumés : à l'inverse de `countQuotations()`, une cotation du réseau masquée en sort.
	 */
	public function testActiveCountFollowsTheSwitch(): void {

		$general = $this->getGeneral();

		if($general === []) {
			return;
		}

		[$eSector, $eQuotationGeneral] = $general;

		$eQuotationNetwork = $this->createNetworkQuotation(self::COMMUNITY, $eSector, 'zzTest compte actif');

		$cSector = new \Collection([$eSector['id'] => $eSector]);

		$count = fn() => SectorLib::countActiveQuotations($this->getStructureCommunity(), $cSector)[$eSector['id']];

		$cQuotation = CommunityLib::getCatalog($this->getStructureCommunity(), eSector: $eSector);

		$this->assertEquals([$eSector['id']], array_values(array_unique($cQuotation->getColumnCollection('sector')->getIds())), 'le catalogue borné à une filière ne rend qu\'elle');
		$this->assertEquals($cQuotation->count(), $count(), 'sans masquage, le compte vaut les lignes du tableau');

		$before = $count();

		$this->update($eQuotationNetwork, FALSE);

		$this->assertEquals($before - 1, $count(), 'la cotation du réseau masquée sort du compte');

		$this->update($eQuotationGeneral, FALSE);

		$this->assertEquals($before - 2, $count(), 'la cotation générale masquée aussi');

		$this->update($eQuotationGeneral, TRUE);

		$this->assertEquals($before - 1, $count(), 'et y revient quand on la rend');

	}

	/**
	 * Deux cotations qui se suivent dans le relevé, masquées toutes les deux, en sortent toutes
	 * les deux. Retirer un élément pendant qu'on parcourt la collection fait sauter le suivant :
	 * la seconde restait à l'écran des prix et dans le document du réseau.
	 */
	public function testNeighbourExclusionsBothLeave(): void {

		$date = date('Y-m-d');
		$month = (int)date('n', strtotime($date));

		// Trois cotations de saison, que le relevé liste même sans prix.
		$this->getQuotationsBaseActive(3, fn(Quotation $eQuotation) => in_array($month, (array)$eQuotation['seasonMonths'], TRUE));

		$cQuotation = ReferenceLib::getByCommunity($this->getStructureCommunity(), $date);

		[$first, $second] = array_slice(array_keys($cQuotation->getArrayCopy()), 0, 2);

		$cQuotationKept = ReferenceLib::getByCommunity($this->getStructureCommunity(), $date, [$first => TRUE, $second => TRUE]);

		$this->assertEquals([FALSE, FALSE], [$cQuotationKept->offsetExists($first), $cQuotationKept->offsetExists($second)], 'les deux voisines masquées sortent du relevé');
		$this->assertEquals($cQuotation->count() - 2, $cQuotationKept->count(), 'et seulement elles');

	}

}
?>
