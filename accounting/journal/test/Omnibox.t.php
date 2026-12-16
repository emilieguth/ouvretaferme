<?php
namespace journal;

/**
 * La recherche du livre journal, en une seule boîte.
 *
 * Deux contrats que le code ne peut rappeler à personne, et un troisième qui se trompe en silence.
 *
 * **L'inventaire des paramètres.** `JournalUi::getOmniboxCriteria()` et `getOmniboxContext()`
 * doivent couvrir, ensemble, tout ce que `page/operations.p.php` lit dans la requête. Un paramètre
 * absent des deux listes n'est ni affiché en jeton ni transporté : la boîte l'efface à chaque geste.
 * Celui qui ajoutera un filtre à la page dans six mois n'aura aucune raison d'ouvrir `Journal.u.php`,
 * et rien ne le lui dira.
 *
 * **L'accord entre le jeton et le filtre.** La page lit la requête pour son compte, l'omnibox pour le
 * sien. Quand les deux lectures divergent, le jeton annonce un filtre que la recherche n'applique
 * pas, ou l'inverse : `?hasDocument=7` a filtré « sans pièce » en affichant « 7 », `?amount=-120.55`
 * a affiché un montant négatif là où la page prend la valeur absolue.
 *
 * **Le décompte du livre des recettes.** `withoutTreasuryLines()` retire des lignes de la page
 * chargée ; le nombre annoncé, lui, porte sur tout l'exercice. Sans `countTreasuryLines()` pour
 * rattraper l'écart, la boîte annonce des écritures que l'écran ne montre sur aucune page : 204
 * annoncées pour 135 montrées sur le premier exercice d'une structure, mesuré le 2026-09-09.
 *
 * Aucune donnée empruntée : le test ne lit que du code et des valeurs qu'il pose lui-même.
 *
 * Lancement : dev/test package=journal file=Omnibox
 */
class OmniboxTest extends \account\AccountingTest {

	/**
	 * Ce que la page lit dans la requête sans que la boîte ait à le porter, et pourquoi.
	 *
	 * Un trou déclaré se lit, un trou tu se découvre en production.
	 */
	private const HORS_OMNIBOX = [
		// La pagination repart de zéro dès qu'un filtre bouge : la page 4 d'une recherche qui n'en
		// compte plus qu'une est vide.
		'page',
		// Lu par l'action `attach`, jamais par l'écran de liste.
		'ids',
		// Ouvre un panneau une fois. Le rejouer à chaque geste rouvrirait l'écriture sans qu'on l'ait
		// demandé.
		'operation',
		// Le message de succès d'une écriture qu'on vient d'enregistrer : il se lit une fois.
		'success',
		// Le segment de chemin décodé par le routage, que getBaseUrl() reconstruit. Sa seule valeur
		// qui dise quelque chose, zéro, est reprise à part par readOmniboxQuery().
		'financialYear',
		// Posé par le routage, jamais lu par la page.
		'structure',
		// Le justificatif dont la fiche a ouvert le livre journal, où ramène la flèche, lu par
		// `CandidateLib::getProofOrigin()` : le premier geste de la boîte quitte la vue ouverte depuis la fiche, et la
		// page revient alors à sa tête sans flèche.
		'proofOrigin',
	];

	/**
	 * Tout paramètre que la page lit est porté par la boîte, ou déclaré hors d'elle.
	 *
	 * L'inventaire est dérivé du source de la page et non recopié : c'est ce qui fait que le test
	 * suit le code au lieu de se périmer avec lui.
	 */
	public function testEveryParameterOfThePageIsCarriedOrDeclared(): void {

		$lus = $this->parametresLusParLaPage();

		$this->assertTrue(count($lus) > 15, 'la lecture du source trouve bien les paramètres : '.count($lus).' relevés');

		$portes = array_merge(
			\journal\JournalUi::getOmniboxCriteria(),
			\journal\JournalUi::getOmniboxContext(),
			self::HORS_OMNIBOX
		);

		$oublies = array_diff($lus, $portes);

		$this->assertEquals([], array_values($oublies), 'aucun paramètre lu par la page n\'échappe à la boîte, sinon elle l\'efface à chaque geste : '.join(', ', $oublies));

	}

	/**
	 * Et l'inverse : une déclaration devenue fausse parce que le paramètre a disparu de la page.
	 *
	 * Sans ce sens de la comparaison, une liste garderait indéfiniment des critères morts, et le
	 * lecteur croirait que la page les lit encore.
	 */
	public function testEveryDeclaredParameterIsStillReadByThePage(): void {

		$lus = $this->parametresLusParLaPage();

		// `margin` et `date` ne sont plus émis par aucun écran mais restent lus, et `unbalanced` est
		// posé par un lien d'alerte : tous trois sont bien dans le source, la comparaison est donc
		// entière.
		$declares = array_merge(\journal\JournalUi::getOmniboxCriteria(), \journal\JournalUi::getOmniboxContext());

		$perimes = array_diff($declares, $lus);

		$this->assertEquals([], array_values($perimes), 'aucune déclaration ne survit à la disparition de son paramètre : '.join(', ', $perimes));

	}

	/**
	 * Les paramètres que `page/operations.p.php` lit dans la requête, dérivés de son source.
	 *
	 * Deux formes de lecture, et les deux comptent : `GET('xxx')` sur la requête brute, et
	 * `$data->omniboxFilters['xxx']` pour les critères que la page prend déjà normalisés. La seconde
	 * a été ajoutée le jour où les trois identifiants y sont passés, et ce test l'a signalé de
	 * lui-même en les déclarant périmés.
	 */
	private function parametresLusParLaPage(): array {

		$source = file_get_contents(\Package::getPath('journal').'/page/operations.p.php');

		if($source === FALSE) {
			$this->assertFail('page/operations.p.php introuvable : le test ne peut pas dériver son inventaire');
		}

		preg_match_all('#(?:GET|REQUEST|get_exists)\(\'([a-zA-Z]+)\'|omniboxFilters\[\'([a-zA-Z]+)\'\]#', $source, $matches);

		return array_values(array_unique(array_filter(array_merge($matches[1], $matches[2]))));

	}

	/**
	 * Le jeton dit ce que la recherche applique, sur les valeurs que la page interprète au lieu de
	 * les reprendre.
	 *
	 * Chaque cas a été vu à l'écran avant d'être écrit ici.
	 */
	public function testATokenSaysWhatTheSearchApplies(): void {

		$cas = [
			// La page teste l'égalité à 1 : tout le reste vaut « sans ».
			['hasDocument', '7', '0'],
			['hasDocument', '1', '1'],
			['cashflowFilter', '0', '0'],
			['needsAsset', '1', '1'],
			// La page prend la valeur absolue du montant.
			['amount', '-120.55', '120.55'],
			['amount', '120.55', '120.55'],
			// Une date mal formée n'est pas appliquée : elle ne doit pas non plus s'afficher.
			['periodStart', 'pasunedate', NULL],
			['periodStart', '2026-03-01', '2026-03-01'],
			['periodEnd', '31/03/2026', '2026-03-31'],
			// Le 31 février n'existe pas.
			['periodStart', '2026-02-31', NULL],
			// Un identifiant qui n'en est pas un ne désigne aucun élément.
			['thirdParty', 'abc', NULL],
			['thirdParty', '4', '4'],
			// Une valeur vide n'est pas un critère.
			['description', '', NULL],
			['description', 'essence', 'essence'],
		];

		foreach($cas as [$criterion, $pose, $attendu]) {

			[, $filters] = \journal\JournalUi::readOmniboxQuery([$criterion => $pose]);

			$this->assertEquals(
				$attendu,
				$filters[$criterion] ?? NULL,
				$criterion.'='.$pose.' est retenu comme '.($attendu ?? 'rien').' par la boîte, comme par la page'
			);

		}

	}

	/**
	 * Un identifiant posté en tableau ne désigne aucun élément.
	 *
	 * ⚠️ `(int)` d'un tableau vaut **1** en PHP, quel que soit son contenu : `?thirdParty[]=42` a
	 * filtré sur le tiers d'identifiant 1, sans jeton pour le dire ni pour l'annuler. La page lit
	 * donc ses trois identifiants dans les filtres normalisés, et non dans la requête brute.
	 *
	 * Le même écran exposé par l'API valide ses entrées avec `Operation::getValidator()`
	 * (`api/Operation_0_1beta.a.php`) : l'écran n'avait pas d'équivalent.
	 */
	public function testAnIdentifierPostedAsAnArrayDesignatesNothing(): void {

		foreach(['thirdParty', 'paymentMethod', 'cashflow'] as $criterion) {

			[, $filters] = \journal\JournalUi::readOmniboxQuery([$criterion => ['42']]);

			$this->assertEquals(NULL, $filters[$criterion] ?? NULL, $criterion.' posté en tableau ne devient pas un identifiant');

		}

		// Le contrôle sait distinguer : le même identifiant, posté normalement, passe.
		[, $filters] = \journal\JournalUi::readOmniboxQuery(['thirdParty' => '42']);

		$this->assertEquals('42', $filters['thirdParty'] ?? NULL, 'un identifiant scalaire reste un identifiant');

	}

	/**
	 * Le contexte traverse la boîte, y compris nu.
	 *
	 * `financialYearReset` est émis **sans valeur** par le cahier de caisse et la facturation
	 * électronique : c'est sa présence qui demande à voir tous les exercices. Le jeter renvoyait sur
	 * le seul exercice courant, où le groupe d'écritures qu'on regardait n'est pas.
	 */
	public function testTheBareResetSurvivesTheBox(): void {

		[$context] = \journal\JournalUi::readOmniboxQuery(['financialYearReset' => '', 'journalCode' => '8']);

		$this->assertEquals('', $context['financialYearReset'] ?? NULL, 'financialYearReset nu est conservé');

		$url = \journal\JournalUi::getOmniboxUrl('/base?', $context, [], []);

		$this->assertTrue(str_contains($url, 'financialYearReset='), 'et il survit à l\'adresse construite : '.$url);
		$this->assertTrue(str_contains($url, 'journalCode=8'), 'l\'onglet aussi : '.$url);

		// Le contrôle sait distinguer : un critère vide, lui, ne doit pas traverser.
		[, $filters] = \journal\JournalUi::readOmniboxQuery(['description' => '']);

		$this->assertEquals([], $filters, 'un critère vide ne devient pas un jeton');

	}

	/**
	 * Le décompte du livre des recettes retire ce que l'écran ne montre pas.
	 *
	 * Le test monte ses quatre écritures : deux lignes de produit et de TVA, qui restent, et deux
	 * contreparties de trésorerie, qui partent. C'est la même règle des deux côtés,
	 * `withoutTreasuryLines()` pour l'affichage et `countTreasuryLines()` pour le nombre.
	 */
	public function testTheCashReceiptsCountDropsTheTreasuryLines(): void {

		$eJournalCode = new JournalCode(['id' => 1, 'code' => JournalSetting::JOURNAL_CODE_SELL]);

		$cOperation = new \Collection([
			new Operation(['id' => 1, 'accountNumber' => '70', 'journalCode' => $eJournalCode]),
			new Operation(['id' => 2, 'accountNumber' => '44571', 'journalCode' => $eJournalCode]),
			new Operation(['id' => 3, 'accountNumber' => '512', 'journalCode' => $eJournalCode]),
			new Operation(['id' => 4, 'accountNumber' => '531', 'journalCode' => $eJournalCode]),
		]);

		$eFinancialYear = clone \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['accountingMode'] = \financialYear\FinancialYear::CASH_RECEIPTS;

		$affichees = OperationLib::withoutTreasuryLines($cOperation, $eFinancialYear)->count();

		$this->assertEquals(2, $affichees, 'l\'écran garde le produit et la TVA, et retire les deux contreparties');

		// Le contrôle sait distinguer : en comptabilité d'engagement, rien n'est retiré.
		$eFinancialYear['accountingMode'] = \financialYear\FinancialYear::ACCOUNTING;

		$this->assertEquals(4, OperationLib::withoutTreasuryLines($cOperation, $eFinancialYear)->count(), 'en engagement, les quatre lignes restent');

	}

	/**
	 * Une famille de choix dit les mêmes mots dans le déroulant et dans le jeton.
	 *
	 * Les deux listes ont vécu séparées le temps d'un après-midi, et rien n'aurait signalé qu'elles
	 * se mettaient à diverger.
	 */
	public function testChoicesAreDeclaredOnce(): void {

		$choices = \journal\JournalUi::getOmniboxChoices();
		$groups = \journal\JournalUi::getOmniboxGroups();

		$this->assertTrue($choices !== [], 'la source des libellés de choix existe');

		foreach($choices as $criterion => $values) {

			$this->assertTrue(isset($groups[$criterion]), $criterion.' a une famille dans le déroulant');
			$this->assertTrue($values !== [], $criterion.' porte au moins une valeur');

			foreach($values as $value => $label) {
				$this->assertTrue(is_string($label) and $label !== '', $criterion.'='.$value.' porte un libellé lisible');
			}

		}

		// Tout critère à choix fixes est bien un critère de la boîte, sans quoi son libellé ne
		// servirait à personne.
		$this->assertEquals([], array_values(array_diff(array_keys($choices), \journal\JournalUi::getOmniboxCriteria())), 'chaque famille de choix est un critère de la boîte');

	}

}
?>
