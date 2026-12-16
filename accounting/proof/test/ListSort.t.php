<?php
namespace proof;

/**
 * Le tri de la liste des justificatifs par colonne (R-45) : le nom affiché, la date du document, la
 * date de dépôt et le montant, dans les deux sens, ce qui n'a pas de valeur en fin de liste. Les
 * justificatifs du décor portent un mot qu'aucun autre de la dev ne porte, et chaque liste se lit sous
 * cette recherche.
 *
 * Lancement : dev/test package=proof file=ListSort
 */
class ListSortTest extends ProofFixtureTest {

	const WORD = 'Cordelierette';

	public function testTheDefaultSortIsTheLatestDeposit(): void {

		$eProofOld = $this->readAs(['createdAt' => '2031-01-05 10:00:00']);
		$eProofNew = $this->readAs(['createdAt' => '2031-03-05 10:00:00']);

		$this->assertEquals(ProofLib::SORT_DEFAULT, ProofLib::getSearch('')->getSort(), 'sans tri demandé, le tri par défaut');
		$this->assertEquals([$eProofNew['id'], $eProofOld['id']], $this->getIds(NULL), 'le dernier dépôt en tête, comme avant le tri par colonne');
		$this->assertEquals([$eProofOld['id'], $eProofNew['id']], $this->getIds('createdAt'), 'et le premier en tête dans l\'autre sens');

	}

	/** « Nouveaux » garde le dernier dépôt en tête, tout autre onglet s'ouvre sur la date du document, la plus récente en tête. */
	public function testEachTabHasItsDefaultSort(): void {

		foreach(ProofLib::VIEWS as $tab) {

			$expected = ($tab === 'todo') ? 'createdAt-' : 'date-';

			$this->assertEquals($expected, ProofLib::getSearch('', NULL, NULL, $tab)->getSort(), 'sans tri demandé, l\'onglet '.$tab);
			$this->assertEquals($expected, ProofLib::getSearch('', NULL, 'fileName', $tab)->getSort(), 'une colonne qui ne trie pas retombe sur le défaut de l\'onglet '.$tab);
			$this->assertEquals('createdAt-', ProofLib::getSearch('', NULL, 'createdAt-', $tab)->getSort(), 'le tri par dépôt reste possible dans l\'onglet '.$tab);

		}

		$this->assertEquals(ProofLib::SORT_DEFAULT, ProofLib::getSearch('')->getSort(), 'une recherche sans onglet est celle de « Nouveaux »');

	}

	/**
	 * Un dossier et la corbeille rangent par date du document, le document sans date à la fin, quel que soit
	 * l'ordre des dépôts ; « Nouveaux » range les mêmes dépôts du dernier au premier.
	 */
	public function testTheListOfATabFollowsItsDefaultSort(): void {

		$cases = [
			Proof::INSURANCE => ['folder' => Proof::INSURANCE],
			'trash' => ['status' => Proof::DELETED],
			'todo' => [],
		];

		foreach($cases as $tab => $values) {

			$eProofOld = $this->readAs($values + ['date' => '2031-02-01', 'createdAt' => '2031-06-05 10:00:00']);
			$eProofRecent = $this->readAs($values + ['date' => '2031-05-01', 'createdAt' => '2031-04-05 10:00:00']);
			$eProofUndated = $this->readAs($values + ['date' => NULL, 'createdAt' => '2031-07-05 10:00:00']);

			$ids = array_values(ProofLib::getByTab($tab, 0, ProofLib::getSearch(self::WORD, NULL, NULL, $tab))->getIds());

			$expected = ($tab === 'todo') ?
				[$eProofUndated['id'], $eProofOld['id'], $eProofRecent['id']] :
				[$eProofRecent['id'], $eProofOld['id'], $eProofUndated['id']];

			$this->assertEquals($expected, $ids, 'l\'onglet '.$tab.' dans l\'ordre de son tri par défaut');

			// Sortis de la recherche du décor sans `build()`, qui ne fait que valider un nom : l'onglet suivant ne lit que les siens
			foreach([$eProofOld, $eProofRecent, $eProofUndated] as $eProof) {
				$eProof['fileName'] = 'lu.pdf';
				ProofLib::update($eProof, ['fileName']);
			}

			$this->assertEquals([], array_values(ProofLib::getByTab($tab, 0, ProofLib::getSearch(self::WORD, NULL, NULL, $tab))->getIds()), 'les dépôts de l\'onglet '.$tab.' sortent de la recherche du décor');

		}

	}

	/**
	 * Le défaut d'un onglet ne passe pas à l'autre : ni celui de l'onglet d'où l'on part, ni celui de l'onglet
	 * visé ne s'écrit dans l'adresse. Un tri choisi, lui, passe d'un onglet à l'autre.
	 */
	public function testTheDefaultSortStaysInItsTab(): void {

		$omnibox = new ProofOmniboxUi();

		$this->assertEquals(NULL, $this->getUrlSort($omnibox->getSearchUrl('todo', ProofLib::getSearch('', NULL, NULL, 'attached'), tabFrom: 'attached')), 'de « Rattachés » trié par défaut, « Nouveaux » s\'ouvre sur son propre défaut');
		$this->assertEquals(NULL, $this->getUrlSort($omnibox->getSearchUrl('attached', ProofLib::getSearch('', NULL, NULL, 'todo'), tabFrom: 'todo')), 'de « Nouveaux » trié par défaut, « Rattachés » s\'ouvre sur son propre défaut');
		$this->assertEquals('date-', $this->getUrlSort($omnibox->getSearchUrl('todo', ProofLib::getSearch('', NULL, 'date-', 'todo'))), '« Nouveaux » trié par date le reste dans son adresse');
		$this->assertEquals('createdAt-', $this->getUrlSort($omnibox->getSearchUrl(Proof::INSURANCE, ProofLib::getSearch('', NULL, 'createdAt-', Proof::INSURANCE))), 'un dossier trié par dépôt le reste dans son adresse');
		$this->assertEquals('amount-', $this->getUrlSort($omnibox->getSearchUrl('todo', ProofLib::getSearch('', NULL, 'amount-', 'attached'), tabFrom: 'attached')), 'un tri choisi passe à l\'onglet suivant');

	}

	private function getUrlSort(string $url): ?string {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query['sort'] ?? NULL;

	}

	public function testAnUnknownSortFallsBackToTheDefault(): void {

		$this->assertEquals(ProofLib::SORT_DEFAULT, ProofLib::getSearch('', NULL, 'fileName')->getSort(), 'une colonne qui ne trie pas');
		$this->assertEquals(ProofLib::SORT_DEFAULT, ProofLib::getSearch('', NULL, 'm1.id; DROP')->getSort(), 'ni une adresse forgée');
		$this->assertEquals('amount-', ProofLib::getSearch('', NULL, 'amount-')->getSort(), 'une colonne qui trie reste posée');

	}

	public function testUndatedProofsComeLastBothWays(): void {

		$eProofEarly = $this->readAs(['date' => '2031-02-01']);
		$eProofLate = $this->readAs(['date' => '2031-06-01']);
		$eProofUndated = $this->readAs(['date' => NULL]);

		$this->assertEquals([$eProofEarly['id'], $eProofLate['id'], $eProofUndated['id']], $this->getIds('date'), 'du plus ancien document au plus récent, le document sans date à la fin');
		$this->assertEquals([$eProofLate['id'], $eProofEarly['id'], $eProofUndated['id']], $this->getIds('date-'), 'du plus récent au plus ancien, toujours à la fin');

	}

	public function testProofsWithoutAmountComeLastBothWays(): void {

		$eProofCredit = $this->readAs(['amount' => -40.0]);
		$eProofInvoice = $this->readAs(['amount' => 120.5]);
		$eProofUnread = $this->readAs(['amount' => NULL]);

		$this->assertEquals([$eProofCredit['id'], $eProofInvoice['id'], $eProofUnread['id']], $this->getIds('amount'), 'le montant signé, celui de la colonne, le justificatif sans montant à la fin');
		$this->assertEquals([$eProofInvoice['id'], $eProofCredit['id'], $eProofUnread['id']], $this->getIds('amount-'), 'dans l\'autre sens aussi');

	}

	/**
	 * Le nom affiché se compose comme `ProofUi::getName()` : le nom donné, sinon le tiers d'un
	 * justificatif lu, sinon le nom du fichier. Un tiers relevé sur un justificatif illisible n'entre pas
	 * dans son nom.
	 */
	public function testTheNameSortReadsTheDisplayedName(): void {

		$eProofRead = $this->readAs(['fileName' => 'zz-'.self::WORD.'.pdf', 'reading' => Proof::READ, 'thirdPartyName' => 'Alpha '.self::WORD]);
		$eProofNamed = $this->readAs(['fileName' => 'yy-'.self::WORD.'.pdf', 'name' => 'Bravo '.self::WORD]);
		$eProofFile = $this->readAs(['fileName' => 'Charlie-'.self::WORD.'.pdf', 'reading' => Proof::UNREADABLE, 'thirdPartyName' => 'Aaa '.self::WORD]);

		$this->assertEquals([$eProofRead['id'], $eProofNamed['id'], $eProofFile['id']], $this->getIds('name'), 'le tiers lu, le nom donné, le nom du fichier');
		$this->assertEquals([$eProofFile['id'], $eProofNamed['id'], $eProofRead['id']], $this->getIds('name-'), 'et à rebours');

	}

	public function testThePeriodFollowsTheSort(): void {

		$eProof = new Proof(['date' => '2031-02-14', 'createdAt' => '2031-04-02 10:00:00']);
		$eProofUndated = new Proof(['date' => NULL, 'createdAt' => '2031-04-02 10:00:00']);

		$this->assertEquals('2031-04-02', $eProof->getPeriod('createdAt-', FALSE), 'trié par dépôt, le jour du dépôt');
		$this->assertEquals('2031-02', $eProof->getPeriod('date', FALSE), 'trié par date, le mois du document');
		$this->assertEquals('2031', $eProof->getPeriod('date-', TRUE), 'dans un dossier, l\'année');
		$this->assertEquals('', $eProofUndated->getPeriod('date', FALSE), 'les documents sans date ensemble');
		$this->assertEquals(NULL, $eProof->getPeriod('name', FALSE), 'trié par nom, aucun intertitre');
		$this->assertEquals(NULL, $eProof->getPeriod('amount-', FALSE), 'trié par montant non plus');

	}

	/** Le tri par dépôt, seul à nommer sa période dans l'intertitre (« Déposés le »), dans un sens comme dans l'autre. */
	public function testOnlyTheDepositSortGroupsByDeposit(): void {

		$this->assertTrue(Proof::isDepositSort('createdAt'), 'le premier dépôt en tête');
		$this->assertTrue(Proof::isDepositSort('createdAt-'), 'le dernier dépôt en tête, le tri par défaut');
		$this->assertTrue(Proof::isDepositSort(ProofLib::SORT_DEFAULT), 'le tri par défaut range par dépôt');

		foreach(['date', 'date-', 'name', 'name-', 'amount', 'amount-'] as $sort) {
			$this->assertFalse(Proof::isDepositSort($sort), 'trié par '.$sort.', la période n\'est pas celle du dépôt');
		}

	}

	/**
	 * Un dépôt qui ouvre un jour absent de « Nouveaux » s'y insère sous un intertitre neuf, en tête ou après le groupe
	 * qui le précède ; un dépôt d'un jour présent se range à côté d'un rang de ce jour. Les dépôts du décor sont datés
	 * après tous ceux de la dev, donc en tête de la liste, et le 5 janvier la ferme.
	 */
	public function testADepositInAnAbsentDayOpensATitle(): void {

		$this->readAs(['createdAt' => '2031-01-05 10:00:00']);

		if($this->assertDecorPresent(
			ProofLib::getByTab('todo', 0, ProofLib::getSearch(''))->getFound() < ProofSetting::PROOFS_PER_PAGE,
			'« Nouveaux » de la structure du décor tient sur une page avec trois dépôts de plus, sans quoi la liste entière se redessine'
		) === FALSE) {
			return;
		}

		$eProofMarch = $this->readAs(['createdAt' => '2031-03-05 10:00:00']);
		$this->assertEquals(['title', NULL], $this->getPosition($eProofMarch), 'le dépôt le plus récent, d\'un jour que la liste n\'a pas, prend un intertitre en tête');

		$eProofFebruary = $this->readAs(['createdAt' => '2031-02-05 10:00:00']);
		$this->assertEquals(['title', $eProofMarch['id']], $this->getPosition($eProofFebruary), 'entre le 5 mars et le 5 janvier, le 5 février prend un intertitre, après le rang du 5 mars');

		$eProofMarchEarly = $this->readAs(['createdAt' => '2031-03-05 08:00:00']);
		$this->assertEquals(['after', $eProofMarch['id']], $this->getPosition($eProofMarchEarly), 'un dépôt plus tôt le 5 mars se range sous l\'intertitre de ce jour, après son rang');

	}

	/** La place que `DepositLib::getPosition()` donne au dépôt : le mode et le rang voisin, aucun en tête. */
	private function getPosition(Proof $eProof): ?array {

		$position = DepositLib::getPosition($eProof);

		return ($position === NULL) ? NULL : [$position['mode'], $position['eProof']->empty() ? NULL : $position['eProof']['id']];

	}

	private function getIds(?string $sort): array {

		return array_values(ProofLib::getByTab('todo', 0, ProofLib::getSearch(self::WORD, NULL, $sort))->getIds());

	}

	private function readAs(array $values): Proof {

		$eProof = $this->depositOk(NULL, self::WORD.'.pdf');

		$values += ['fileName' => self::WORD.'.pdf'];

		foreach($values as $property => $value) {
			$eProof[$property] = $value;
		}

		// Posé sans `build()`, comme `ReadLib::write()` qui écrit ce que la lecture a relevé : le décor
		// fixe aussi la date de dépôt, que rien ne laisse écrire
		ProofLib::update($eProof, array_keys($values));

		return ProofLib::getById($eProof['id'], Proof::getSelection());

	}

}
?>
