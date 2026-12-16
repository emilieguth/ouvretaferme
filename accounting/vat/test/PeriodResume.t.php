<?php
namespace vat;

/**
 * Une déclaration déposée ne se redécoupe pas, où qu'elle tombe dans l'exercice.
 *
 * Une déclaration partie à l'administration garde les bornes sous lesquelles elle est partie : ni
 * ses dates ni sa date limite ne se recalculent. Le reste de l'exercice suit sa fréquence : les
 * périodes calculées qu'une déposée couvre disparaissent, celles qu'elle chevauche sont rognées, les
 * autres restent entières.
 *
 * Le produit ne permet plus de changer la fréquence après un dépôt (FinancialYear::acceptUpdateVat()) :
 * ces cas sont ceux des déclarations stockées sous une forme ancienne, déposées avant le paramétrage
 * par exercice quand la fréquence de la structure a pu changer dans l'année, ou rattachées au mauvais
 * exercice (cas réel).
 *
 * ⚠️ Une première version reprenait « au lendemain du dernier jour déposé ». Elle faisait disparaître
 * toutes les périodes non déposées qui précèdent une déposée — mesuré par le relecteur sur la copie
 * de prod : T1 perdu quand seul T2 est déposé (un cas réel), trois trimestres perdus sur un exercice
 * décalé dont seul le dernier est déposé (un second cas). Aucun des tests d'alors ne déposait
 * ailleurs qu'à l'ouverture. Les deux cas sont ici.
 *
 * Données : l'exercice 2026 de F1, ouvert et calendaire, emprunté en mémoire (cloné, jamais écrit) ;
 * les déclarations insérées le sont dans une transaction annulée en tearDown. Le décor ne pose aucune
 * déclaration sur F1 (`FixtureLib`), donc aucune ne croise les intervalles éprouvés.
 *
 * Lancement : dev/test package=vat file=PeriodResume
 */
class PeriodResumeTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	private \structure\Structure $eStructure;
	private \financialYear\FinancialYear $eFinancialYear;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(self::STRUCTURE)->get();
		$this->eFinancialYear = new \financialYear\FinancialYear();

		if($this->eStructure->notEmpty()) {

			\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);

			foreach(\financialYear\FinancialYearLib::getAll() as $e) {
				if($e['startDate'] === '2026-01-01' and $e['endDate'] === '2026-12-31') {
					$this->eFinancialYear = $e;
				}
			}

		}

	}

	public function setUp(): void {
		if($this->eFinancialYear->notEmpty()) {
			Declaration::model()->beginTransaction();
		}
	}

	public function tearDown(): void {
		if($this->eFinancialYear->notEmpty()) {
			Declaration::model()->rollBack();
		}
	}

	/**
	 * Tous les cas ci-dessous datent leurs périodes sur un exercice calendaire 2026. Sans lui, le test
	 * échoue en le disant, plutôt que de passer au vert sans avoir rien éprouvé.
	 */
	private function premise(): bool {

		$this->assertTrue($this->eFinancialYear->notEmpty(), 'prémisse : F1 porte un exercice calendaire 2026');

		return $this->eFinancialYear->notEmpty();

	}

	/**
	 * L'exercice 2026, cloné avec la fréquence et les dates que le cas veut lui donner. Cloné :
	 * FinancialYearLib::getAll() mémoïse ses éléments, écrire dessus les poserait sur l'exercice que
	 * les autres méthodes reliront.
	 */
	private function financialYear(?string $vatFrequency, string $startDate = '2026-01-01', string $endDate = '2026-12-31'): \financialYear\FinancialYear {

		$eFinancialYear = clone $this->eFinancialYear;
		$eFinancialYear['vatSystem'] = ($vatFrequency === NULL) ? NULL : \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = $vatFrequency;
		$eFinancialYear['startDate'] = $startDate;
		$eFinancialYear['endDate'] = $endDate;

		return $eFinancialYear;

	}

	private function user(): \user\User {
		return \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();
	}

	/**
	 * Une déclaration, rattachée à l'exercice qu'on lui donne, avec une date limite qui ne doit pas se
	 * recalculer.
	 */
	private function insertDeclaration(\financialYear\FinancialYear $eFinancialYear, string $from, string $to, string $limit, string $status = Declaration::DECLARED): void {

		$eDeclaration = new Declaration([
			'financialYear' => $eFinancialYear,
			'from' => $from,
			'to' => $to,
			'limit' => $limit,
			'cerfa' => Declaration::CA3,
			'cerfaYear' => 2025,
			'data' => ['0010' => 0],
			'status' => $status,
			// Aucun utilisateur connecté en CLI, et la colonne n'est pas nullable
			'createdBy' => $this->user(),
			'updatedBy' => $this->user(),
		]);

		// Hors build() : `DeclarationLib::saveCerfa()` tire le formulaire et son millésime de l'exercice et enregistre un
		// brouillon, quand le cas fixe le formulaire, le millésime et le statut déposé. La transaction de la méthode l'emporte.
		Declaration::model()->insert($eDeclaration);

	}

	/**
	 * Les bornes des périodes, « from>to », dans leur ordre.
	 */
	private function bounds(\financialYear\FinancialYear $eFinancialYear): array {

		return array_map(
			fn(array $period) => $period['from'].'>'.$period['to'],
			array_values(VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear))
		);

	}

	/**
	 * Un trimestre déposé sous une forme ancienne sur un exercice annuel (avant le paramétrage par exercice,
	 * quand la fréquence de la structure a pu changer, ou rattaché au mauvais exercice) : il reste tel qu'il
	 * est parti, et l'annuel ne couvre que le reste de l'exercice. Le produit ne permet plus de créer ce cas.
	 */
	public function testAStoredQuarterInAnAnnualYearIsKept(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::ANNUALLY);

		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-03-31', '2026-05-15');

		$this->assertEquals(['2026-01-01>2026-03-31', '2026-04-01>2026-12-31'], $this->bounds($eFinancialYear), 'le trimestre déposé, puis l\'annuel sur le reste');

		$periods = array_values(VatLib::getAllPeriodForFinancialYear($this->eStructure, $eFinancialYear));
		$this->assertEquals('2026-05-15', $periods[0]['limit'], 'la date limite de la déposée est relue, pas recalculée');

	}

	/**
	 * Sans rien de déposé, les périodes sont celles d'avant la règle : rien n'est rogné.
	 */
	public function testWithoutADeclarationNothingIsTruncated(): void {

		if($this->premise() === FALSE) { return; }

		$this->assertEquals(['2026-01-01>2026-12-31'], $this->bounds($this->financialYear(\financialYear\FinancialYear::ANNUALLY)), 'une seule période annuelle, entière');
		$this->assertEquals(4, count($this->bounds($this->financialYear(\financialYear\FinancialYear::QUARTERLY))), 'quatre trimestres entiers');

	}

	/**
	 * Le premier cas réel : seul le deuxième trimestre est déposé. Le premier doit rester
	 * déclarable — la reprise « au lendemain du dernier jour déposé » le faisait disparaître.
	 */
	public function testAPeriodBeforeTheDeclaredOneRemains(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::QUARTERLY);

		$this->insertDeclaration($eFinancialYear, '2026-04-01', '2026-06-30', '2026-08-15');

		$this->assertEquals(
			['2026-01-01>2026-03-31', '2026-04-01>2026-06-30', '2026-07-01>2026-09-30', '2026-10-01>2026-12-31'],
			$this->bounds($eFinancialYear),
			'les quatre trimestres, dont le premier, qui précède la déposée'
		);

	}

	/**
	 * Le second cas réel : un exercice décalé dont seul le dernier trimestre est déposé. Les
	 * trois qui le précèdent doivent rester — la reprise en perdait trois.
	 */
	public function testAShiftedYearKeepsTheQuartersBeforeItsLastDeclared(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::QUARTERLY, '2026-04-01', '2027-03-31');

		$this->insertDeclaration($eFinancialYear, '2027-01-01', '2027-03-31', '2027-05-15');

		$this->assertEquals(
			['2026-04-01>2026-06-30', '2026-07-01>2026-09-30', '2026-10-01>2026-12-31', '2027-01-01>2027-03-31'],
			$this->bounds($eFinancialYear),
			'trois trimestres calculés, puis le dernier, déposé'
		);

	}

	/**
	 * Une déposée qui chevauche une période calculée la rogne au lendemain de sa fin.
	 */
	public function testTheQuarterOverlappingADeclaredOneIsTruncated(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::QUARTERLY);

		// Déposée sur les cinq premiers mois sous une forme ancienne, avant le paramétrage par exercice
		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-05-31', '2026-07-15');

		$this->assertEquals(
			['2026-01-01>2026-05-31', '2026-06-01>2026-06-30', '2026-07-01>2026-09-30', '2026-10-01>2026-12-31'],
			$this->bounds($eFinancialYear),
			'la déposée, puis juin seul, puis deux trimestres entiers'
		);

	}

	/**
	 * Une déposée stockée sous une forme ancienne au milieu d'une période calculée la coupe en deux : ni
	 * l'avant ni l'après ne se perdent.
	 */
	public function testAStoredPeriodInTheMiddleOfAnAnnualYearKeepsBothSides(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::ANNUALLY);

		$this->insertDeclaration($eFinancialYear, '2026-04-01', '2026-06-30', '2026-08-15');

		$this->assertEquals(
			['2026-01-01>2026-03-31', '2026-04-01>2026-06-30', '2026-07-01>2026-12-31'],
			$this->bounds($eFinancialYear),
			'l\'annuel avant la déposée, la déposée, l\'annuel après'
		);

	}

	/**
	 * Un exercice entièrement déclaré ne propose plus rien.
	 */
	public function testAFullyDeclaredYearProposesNothingMore(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::QUARTERLY);

		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-12-31', '2027-05-15');

		$this->assertEquals(['2026-01-01>2026-12-31'], $this->bounds($eFinancialYear), 'la seule période est la déposée');

	}

	/**
	 * Un brouillon n'est pas parti à l'administration : il ne tient pas sa période.
	 */
	public function testADraftDoesNotHoldItsPeriod(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::ANNUALLY);

		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-03-31', '2026-05-15', Declaration::DRAFT);

		$this->assertEquals(['2026-01-01>2026-12-31'], $this->bounds($eFinancialYear), 'le brouillon ne découpe rien');

	}

	/**
	 * Le troisième cas réel : une déposée rattachée à l'exercice voisin. Elle couvre des dates de
	 * celui-ci, et c'est la période qui compte : elle n'y est pas redécoupée.
	 */
	public function testADeclarationAttachedToAnotherYearStillHoldsItsDates(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::QUARTERLY);

		$eFinancialYearOther = \financialYear\FinancialYearLib::getPreviousFinancialYear($this->eFinancialYear);
		$this->assertTrue($eFinancialYearOther->notEmpty(), 'prémisse : un exercice précédent existe');

		$this->insertDeclaration($eFinancialYearOther, '2026-01-01', '2026-05-31', '2026-07-15');

		$this->assertEquals(
			['2026-01-01>2026-05-31', '2026-06-01>2026-06-30', '2026-07-01>2026-09-30', '2026-10-01>2026-12-31'],
			$this->bounds($eFinancialYear),
			'la déposée tient ses dates, quel que soit son rattachement'
		);

	}

	/**
	 * Sans fréquence, la liste garde ce qui est déposé et n'invente rien.
	 *
	 * La liste seulement : l'écran de TVA, lui, renvoie vers la synthèse un exercice sans réglage
	 * (vat.p.php), qui n'y montrera donc pas ces déclarations. Aucun cas en données au 12/09/2026.
	 */
	public function testWithoutAFrequencyOnlyTheDeclaredRemain(): void {

		if($this->premise() === FALSE) { return; }

		$eFinancialYear = $this->financialYear(NULL);

		$this->insertDeclaration($eFinancialYear, '2026-01-01', '2026-03-31', '2026-05-15');

		$this->assertEquals(['2026-01-01>2026-03-31'], $this->bounds($eFinancialYear), 'la déposée, et elle seule');

	}

}
?>
