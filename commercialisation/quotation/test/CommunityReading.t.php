<?php
namespace quotation;

/**
 * Les lectures d'une collecte (chantier mercuriale des réseaux, lots lecture et membre-2, puis
 * mercuriale/ajustements L2). Régions est un onglet de la page d'une collecte, sur ses prix.
 *
 * - **Régions** reste derrière la bêta (`QuotationSetting::hasRegionComparison()`) : hors de la
 *   liste, l'adresse n'existe pas, duel compris.
 * - **Elle est réservée à qui administre le réseau** : un membre lit les prix de la collecte sur
 *   sa page, et l'adresse lui est refusée.
 * - **L'ancienne adresse des Départements** d'une collecte mène à sa page.
 * - **Les anciennes adresses** du réseau (`/regions`, `/regions/{area}`, `/departements`) sont
 *   retirées.
 *
 * Aucun des deux utilisateurs du décor n'est dans la liste de la bêta, et rien ici n'emprunte de
 * réseau de production.
 *
 * Décor partagé avec CommunityEntry (`CommunityDecorTest`).
 *
 * Lancement : dev/test package=quotation file=CommunityReading
 */
class CommunityReadingTest extends CommunityDecorTest {

	private function seedCollectOpen(): Collect {
		return $this->seedCollect(date('Y-m-d', \Clock::shift('+7 days')), TRUE);
	}

	private function seedCollectClosed(): Collect {

		$eCollect = $this->seedCollectOpen();

		CollectLib::close($eCollect);

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	private function getPathCollect(Collect $eCollect): string {
		return $this->getPath().'/collecte/'.$eCollect['id'];
	}

	public function testRegionsNeedTheBeta(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollectClosed();

		// Les régions sont un onglet d'administration : le membre est refusé avant que la bêta se pose.
		foreach([
			[$this->eUserAdmin, \NotExpectedAction::class],
			[$this->eUserMember, \NotAllowedAction::class],
		] as [$eUser, $action]) {

			$this->assertFalse(QuotationSetting::hasRegionComparison($eUser), 'l\'utilisateur '.$eUser['email'].' est hors de la bêta');

			foreach(['/regions', '/regions/'.QuotationSetting::COUNTRY_SPLIT] as $suffix) {

				$data = $this->callRoute($eUser, $this->getPathCollect($eCollect).$suffix);

				$this->assertEquals($action, $data->action, 'l\'adresse '.$suffix.' de la collecte est fermée à '.$eUser['email']);
				$this->assertFalse(isset($data->comparison), 'et rien n\'y est calculé');

			}

		}

	}

	public function testFormerAddressesAreGone(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		foreach(['/regions', '/regions/'.QuotationSetting::COUNTRY_SPLIT, '/departements'] as $suffix) {
			$this->assertEquals([], \Route::getCompatiblePages($this->getPath().$suffix), 'l\'adresse '.$suffix.' du réseau n\'existe plus');
		}

		$this->assertTrue(\Route::getCompatiblePages($this->getPath().'/cotations') !== [], 'le contrôle sait reconnaitre une adresse qui existe');

	}

	/**
	 * L'onglet Départements a quitté la page d'une collecte : son ancienne adresse mène à la page,
	 * pour qui pouvait la lire comme pour le membre, que la page trie elle-même.
	 */
	public function testDepartmentsLeadToTheCollect(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollectClosed();
		$path = $this->getPathCollect($eCollect).'/departements';

		foreach([$this->eUserAdmin, $this->eUserMember] as $eUser) {

			$data = $this->callRoute($eUser, $path);

			$this->assertEquals(
				[\PermanentRedirectAction::class, CollectUi::url($this->eStructureNetwork, $eCollect)],
				[$data->action, $data->url ?? NULL],
				'l\'ancienne adresse des départements mène '.$eUser['email'].' à la page de la collecte'
			);

		}

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.($eCollect['id'] + 1000000).'/departements');

		$this->assertEquals(\NotExistsAction::class, $data->action, 'une collecte qui n\'est pas celle du réseau ne mène nulle part');

	}

	/**
	 * Régions est l'onglet de lecture de la page d'une collecte, sous sa tête, et non une entrée de
	 * la rangée des relevés. Sans lui, la page n'a pas de rangée.
	 */
	public function testReadingsHangUnderTheCollect(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollectClosed();

		$ui = new CollectUi();

		$this->assertEquals('', $ui->getReadingTabs($this->eStructureNetwork, $this->seedCollectOpen(), 'collect', TRUE), 'une collecte en cours n\'a pas de prix, donc pas de rangée');

		$h = $ui->getReadingTabs($this->eStructureNetwork, $eCollect, 'results', FALSE);
		$hrefRegions = 'href="'.CollectUi::urlReading($this->eStructureNetwork, $eCollect, 'regions').'"';

		$this->assertTrue(
			str_contains($h, 'href="'.CollectUi::url($this->eStructureNetwork, $eCollect).'"') and
			str_contains($h, 'href="'.CollectUi::urlReading($this->eStructureNetwork, $eCollect, 'participants').'"') and
			str_contains($h, $hrefRegions) === FALSE,
			'hors de la bêta, une collecte terminée porte Résultats à son adresse et Collecte à côté, sans Régions'
		);

		$h = $ui->getReadingTabs($this->eStructureNetwork, $eCollect, 'regions', TRUE);

		$this->assertTrue(str_contains($h, $hrefRegions), 'la rangée porte Régions sous la bêta');

		$this->assertEquals('', new CommunityUi()->getTabs($this->eStructureNetwork, 'collects', manage: FALSE), 'un membre n\'a qu\'une entrée, donc aucune rangée d\'onglets');

	}

}
?>
