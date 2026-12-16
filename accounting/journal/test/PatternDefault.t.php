<?php
namespace journal;

/**
 * Le jeu des 10 trames livrées d'origine, validé une fois ici plutôt qu'à chaque pose.
 *
 * `PatternLib::createDefault()` écrit les lignes en direct, sans passer par `syncLines()`. C'est
 * délibéré : `syncLines()` construit un `PropertyList('update')` sans callback, donc `buildIndex()`
 * n'y applique que les contraintes du `.yml` — sur un jeu **constant**, la réponse serait la même
 * pour les 5 890 structures. Et les trois contrôles de trame vivent dans `Pattern::build()`, que la
 * pose ne traverse pas. Les faire tourner à chaque pose coûterait une centaine de requêtes par
 * structure, dans une requête HTTP, pour une réponse connue d'avance.
 *
 * La contrepartie de ce choix, c'est ce test : le jeu doit passer les contrôles auxquels il
 * échappe au runtime. S'il tombe, ce n'est pas le code de pose qui est en cause, c'est le jeu
 * lui-même — une trame dont les lignes ne couvrent pas le montant, ou dont la TVA est incohérente.
 *
 * Lancement : dev/test package=journal file=PatternDefault
 */
class PatternDefaultTest extends \account\AccountingTest {

	private function createDefaultPatterns(): \Collection {

		$eStructure = \structure\Structure::getConnected();

		// La pose est idempotente par le compte des trames existantes : une structure de test qui
		// en porte déjà rendrait un jeu incomplet et ferait échouer les contrôles pour la mauvaise
		// raison. On repart donc d'une table vide.
		foreach(Pattern::model()->select('id')->getCollection() as $ePattern) {
			PatternLib::delete($ePattern);
		}

		PatternLib::createDefault(\financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

		return Pattern::model()
			->select(Pattern::getSelection())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les trois cas de la règle arrêtée par l'utilisatrice le 29/08, éprouvés d'un bloc parce que
	 * c'est leur combinaison qui a été arbitrée, pas chaque branche isolément.
	 *
	 * Au livre des recettes, rien n'est livré : toutes les lignes iraient sur le compte d'achats et
	 * huit trames sur dix seraient l'exact doublon d'une autre, mesuré sur le jeu posé avant cette
	 * règle. Le régime de TVA n'y change donc rien.
	 *
	 * Le régime de TVA se passe en paramètre : aucune structure de dev n'est à la fois non
	 * assujettie et vierge de trames, et `createDefault()` ne s'exécute que sur une table vide.
	 * La tenue, elle, se lit sur l'exercice, qu'on fabrique sans toucher à la base.
	 */
	public function testTheSetFollowsTheRegime(): void {

		$eEngagement = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$eCashReceipts = new \financialYear\FinancialYear($eEngagement->getArrayCopy());
		$eCashReceipts['accountingMode'] = \financialYear\FinancialYear::CASH_RECEIPTS;

		$vider = function() {
			foreach(Pattern::model()->select('id')->getCollection() as $ePattern) {
				PatternLib::delete($ePattern);
			}
		};

		$poser = function(\financialYear\FinancialYear $eFinancialYear, bool $hasVat) use($vider) {

			$vider();
			PatternLib::createDefault($eFinancialYear, $hasVat);

			$cPatternLine = PatternLine::model()
				->select('accountNumber')
				->getCollection();

			return [
				'trames' => Pattern::model()->count(),
				'comptes' => array_values(array_unique($cPatternLine->getColumn('accountNumber'))),
			];

		};

		$engagementAvecVat = $poser($eEngagement, TRUE);
		$this->assertEquals(10, $engagementAvecVat['trames'], 'compta complète et TVA : le jeu entier');
		$this->assertEquals(FALSE, in_array('60', $engagementAvecVat['comptes']), 'avec ses comptes précis');

		$engagementSansVat = $poser($eEngagement, FALSE);
		$this->assertEquals(9, $engagementSansVat['trames'], 'sans TVA, le complément de TVA n\'a plus d\'objet');

		$recettesAvecVat = $poser($eCashReceipts, TRUE);
		$this->assertEquals(0, $recettesAvecVat['trames'], 'au livre des recettes, aucune trame');

		$recettesSansVat = $poser($eCashReceipts, FALSE);
		$this->assertEquals(0, $recettesSansVat['trames'], 'et le régime de TVA n\'y change rien');

		$vider();

	}

	public function testTheSetHasTenPatterns(): void {

		$cPattern = $this->createDefaultPatterns();

		$this->assertEquals(10, $cPattern->count(), 'le jeu livré compte 10 trames');

	}

	public function testEveryPatternPassesItsOwnChecks(): void {

		$cPattern = $this->createDefaultPatterns();

		foreach($cPattern as $ePattern) {

			$fw = new \FailWatch();

			PatternLib::checkLines($ePattern['cPatternLine']);

			$this->assertEquals(TRUE, $fw->ok(), 'la trame « '.$ePattern['name'].' » passe les trois contrôles');

		}

	}

	public function testEveryPatternIsMarkedAsDelivered(): void {

		$cPattern = $this->createDefaultPatterns();

		foreach($cPattern as $ePattern) {
			$this->assertEquals(TRUE, $ePattern['isDefault'], 'la trame « '.$ePattern['name'].' » porte le marqueur livrée d\'origine');
			$this->assertEquals(Pattern::ACTIVE, $ePattern['status'], 'la trame « '.$ePattern['name'].' » est livrée active');
		}

	}

	/**
	 * Le taux et le coefficient vont ensemble, sinon la TVA disparaît sans bruit.
	 *
	 * `PatternLib::getVatRate()` rend 0,00 dès que `vatCoefficient` est NULL, **avant même de lire
	 * le taux**. Une ligne à 20 % sans coefficient ne produit donc aucune TVA déductible, et la
	 * trame fait moins bien que la saisie qu'elle remplace.
	 *
	 * Ce défaut a été livré une fois, le 27/08, et aucun des trois contrôles ne pouvait le voir :
	 * `checkVatRate()` saute justement les lignes à coefficient NULL. C'est pour ça que cette
	 * assertion existe et qu'elle ne passe pas par eux.
	 */
	public function testEveryTaxedLineCarriesItsCoefficient(): void {

		$cPattern = $this->createDefaultPatterns();

		$cPatternLine = PatternLine::model()
			->select('pattern', 'accountNumber', 'vatRate', 'vatCoefficient')
			->wherePattern('IN', $cPattern)
			->getCollection();

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine['vatRate'] === NULL) {
				continue;
			}

			$this->assertEquals(
				TRUE,
				$ePatternLine['vatCoefficient'] !== NULL,
				'la ligne sur '.$ePatternLine['accountNumber'].' porte un taux de '.$ePatternLine['vatRate'].' % et donc un coefficient'
			);

		}

	}

	/**
	 * Ce que la trame produit vraiment, sur un montant réel.
	 *
	 * L'assertion précédente garde le couple taux/coefficient dans la table ; celle-ci mesure la
	 * sortie de `apply()`. Une trame « Carburant non stocké » sur 120 € TTC à 20 % doit rendre
	 * 100,00 HT et 20,00 de TVA — soit exactement ce que donne la saisie à la main du compte 60614.
	 * Le jeu livré le 27/08 rendait 120,00 et 0,00 : la trame faisait moins bien que la saisie
	 * qu'elle remplace, et aucun contrôle ne le voyait. Le cas portait alors sur les semences, trame
	 * retirée du jeu le 29/08 ; c'est la propriété qui compte, pas la trame qui la porte.
	 */
	public function testAppliedPatternProducesItsVat(): void {

		// Par son compte et non par son nom, qui est un texte d'UI.
		$ePattern = $this->createDefaultPatterns()->find(fn($e) => (
			$e['cPatternLine']->count() === 1 and
			in_array($e['cPatternLine']->first()['accountNumber'], ['60614', '6061'])
		))->first();

		$this->assertEquals(TRUE, $ePattern->notEmpty(), 'la trame du carburant est posée');

		$cOperation = PatternLib::apply(
			$ePattern,
			120.0,
			'TEST TVA',
			date('Y-m-d'),
			\financialYear\FinancialYearLib::getCurrentOpenFinancialYear()
		);

		$this->assertEquals(1, $cOperation->count(), 'la trame rend une écriture');

		$eOperation = $cOperation->first();

		$this->assertEquals(100.00, round($eOperation['amount'], 2), 'le hors taxes est celui du taux normal');
		$this->assertEquals(20.00, round($eOperation['vatAmount'], 2), 'la TVA déductible n\'est pas perdue');

	}

	/**
	 * La trame du véhicule de tourisme est la seule du jeu à ne déduire qu'une part de sa TVA.
	 *
	 * Elle porte donc les deux choses que les autres n'ont pas : un coefficient inférieur à 100, et
	 * l'écriture de complément qui reprend la part non déduite. Cette écriture-là porte un libellé
	 * propre : sans lui, elle hériterait de celui de la saisie et rien ne la distinguerait de
	 * l'achat lui-même dans le livre journal.
	 */
	public function testPassengerVehicleFuelCarriesItsNonDeductibleVat(): void {

		$cPattern = $this->createDefaultPatterns();

		$ePattern = $cPattern->find(fn($e) => $e['cPatternLine']->find(
			fn($l) => $l['amountMode'] === PatternLine::VAT_COMPLEMENT
		)->notEmpty())->first();

		$this->assertEquals(TRUE, $ePattern->notEmpty(), 'une trame livrée porte un complément de TVA');

		$cPatternLine = PatternLib::getLines($ePattern);

		$this->assertEquals(2, $cPatternLine->count(), 'elle compte deux écritures');

		[$eAchat, $eComplement] = array_values(iterator_to_array($cPatternLine));

		$this->assertEquals(20.0, (float)$eAchat['vatRate'], 'l\'achat est à 20 %');
		$this->assertEquals(80.0, (float)$eAchat['vatCoefficient'], 'dont 80 % seulement sont déductibles');

		$this->assertEquals(PatternLine::VAT_COMPLEMENT, $eComplement['amountMode'], 'la seconde écriture reprend la part non déduite');
		$this->assertEquals(TRUE, $eComplement['description'] !== NULL, 'et elle porte son propre libellé');

		// Une écriture sans TVA n'annonce pas de règle de TVA : elle sortirait sinon en « déductible ».
		$cOperation = PatternLib::apply(
			$ePattern, 120.0, 'TEST', date('Y-m-d'),
			\financialYear\FinancialYearLib::getCurrentOpenFinancialYear()
		);

		$this->assertEquals(2, $cOperation->count(), 'la trame produit ses deux écritures');

		[$eOperationAchat, $eOperationComplement] = array_values(iterator_to_array($cOperation));

		$this->assertEquals([100.0, 16.0], [round($eOperationAchat['amount'], 2), round($eOperationAchat['vatAmount'], 2)], 'l\'achat déduit 80 % de sa TVA');
		$this->assertEquals(4.0, round($eOperationComplement['amount'], 2), 'le complément reprend les 4 € non déduits');
		$this->assertEquals(NULL, $eOperationComplement['vatRule'] ?? NULL, 'et il ne porte aucune règle de TVA');

	}

	/**
	 * Chaque compte cité doit exister dans le plan comptable de la structure, sans quoi
	 * `hasMissingAccount()` écarterait la trame à l'affichage — silencieusement, sans erreur.
	 */
	public function testEveryAccountExists(): void {

		$cPattern = $this->createDefaultPatterns();

		$cPatternLine = PatternLine::model()
			->select('pattern', 'accountNumber')
			->wherePattern('IN', $cPattern)
			->getCollection();

		$accountNumbers = array_unique($cPatternLine->getColumn('accountNumber'));

		$cAccount = \account\Account::model()
			->select('class')
			->whereClass('IN', $accountNumbers)
			->getCollection();

		$existing = $cAccount->getColumn('class');

		foreach($accountNumbers as $accountNumber) {
			$this->assertEquals(TRUE, in_array($accountNumber, $existing), 'le compte '.$accountNumber.' existe dans le plan');
		}

	}

	/**
	 * Chaque trame livrée doit pouvoir se réenregistrer sans être modifiée.
	 *
	 * C'est le contrôle qui manquait : la pose écrit en direct, donc sans passer par `build()`, et
	 * rien ne garantissait que ce qu'elle écrit soit acceptable par le formulaire. Le 27/08, 19
	 * trames sur 26 étaient refusées en `vatCoefficient.missing` — enregistrables par la migration,
	 * inenregistrables par l'écran qui les affiche.
	 *
	 * On rejoue exactement ce que poste le formulaire, champ par champ, sans rien changer.
	 */
	public function testEveryPatternCanBeSavedUnchanged(): void {

		$cPattern = $this->createDefaultPatterns();

		foreach($cPattern as $ePattern) {

			$cPatternLine = PatternLine::model()
				->select(PatternLine::getSelection())
				->wherePattern($ePattern)
				->sort(['position' => SORT_ASC])
				->getCollection();

			$input = [
				'name' => $ePattern['name'],
				'privateShare' => $ePattern['privateShare'],
				'privateAccountNumber' => $ePattern['privateAccountNumber'],
				'privateAccountLabel' => $ePattern['privateAccountLabel'],
			];

			$index = 0;

			foreach($cPatternLine as $ePatternLine) {

				foreach(['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient'] as $property) {
					$input[$property][$index] = $ePatternLine[$property];
				}

				$input['lineId'][$index] = $ePatternLine['id'];

				$index++;

			}

			$fw = new \FailWatch();

			$ePattern->build(PatternLib::getPropertiesUpdate(), $input);

			$this->assertEquals(TRUE, $fw->ok(), 'la trame « '.$ePattern['name'].' » se réenregistre telle quelle');

		}

	}

	/**
	 * Le jeu doit tenir sur un autre plan comptable que l'agricole.
	 *
	 * Plusieurs des comptes cités n'existent qu'au plan agricole — `602211`, `60611`, `60613`,
	 * `60614` — et une structure peut tenir le plan général ou celui des associations, où l'eau est
	 * `6061` et non `60611`. Chaque écriture propose donc plusieurs comptes, du plus précis au plus
	 * général.
	 *
	 * On retire ici trois comptes dont le repli existe **aussi** au plan agricole (`6161` → `616`,
	 * `6226` → `622`, `6612` → `661`) : c'est le seul cas éprouvable sans fabriquer de comptes,
	 * aucune structure de dev n'étant sur un autre plan. Les autres ont été vérifiés à la main le
	 * 27/08 sur une structure, plan général reconstitué, toutes les trames posées.
	 */
	public function testTheSetFallsBackWhenAnAccountIsMissing(): void {

		$precise = ['6161', '6226', '6612'];

		$cAccount = \account\Account::model()
			->select('id', 'class')
			->whereClass('IN', $precise)
			->getCollection();

		// Un compte par classe ET par exercice : la structure de test en a plusieurs, donc on compte
		// les classes distinctes et non les lignes.
		$this->assertEquals(3, count(array_unique($cAccount->getColumn('class'))), 'les trois classes précises sont bien là au départ');

		foreach($cAccount as $eAccount) {
			\account\Account::model()->whereId($eAccount)->delete();
		}

		// createDefault() lit les comptes par AccountLib::deferred() : la suppression directe ci-dessus
		// ne passe pas par AccountLib::delete(), qui aurait invalidé le mémo lui-même.
		\account\AccountLib::emptyCache(\structure\Structure::getConnected(), \financialYear\FinancialYearLib::getLastOpen());

		$cPattern = $this->createDefaultPatterns();

		$this->assertEquals(10, $cPattern->count(), 'les 10 trames tiennent sans les comptes précis');

		$cPatternLine = PatternLine::model()
			->select('accountNumber')
			->wherePattern('IN', $cPattern)
			->getCollection();

		$accountNumbers = $cPatternLine->getColumn('accountNumber');

		foreach($precise as $accountNumber) {
			$this->assertEquals(FALSE, in_array($accountNumber, $accountNumbers), 'aucune écriture ne cite '.$accountNumber.', absent du plan');
		}

		$this->assertEquals(TRUE, in_array('616', $accountNumbers), 'l\'assurance retombe sur 616');
		$this->assertEquals(TRUE, in_array('622', $accountNumbers), 'les honoraires retombent sur 622');
		$this->assertEquals(TRUE, in_array('661', $accountNumbers), 'les intérêts retombent sur 661');

	}

	/**
	 * Le garde-fou de la pose : une structure qui a déjà des trames n'en reçoit pas une seconde
	 * fournée. C'est lui qui rend la migration rejouable sans inventer de palier de version.
	 */
	public function testPosingTwiceChangesNothing(): void {

		$this->createDefaultPatterns();

		PatternLib::createDefault(\financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

		$this->assertEquals(10, Pattern::model()->count(), 'la seconde pose ne double pas le jeu');

	}

}
