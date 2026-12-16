<?php
namespace financialYear;

/**
 * Le régime de TVA et la fréquence de déclaration, portés par l'exercice.
 *
 * Ils décidaient jusqu'ici de deux faits qui ne sont ni datés ni le critère légal : une fréquence
 * unique pour toute la vie de la structure, et un régime deviné d'après le plan comptable de
 * l'exercice. Ce test fixe ce qui les remplace : une matrice tirée du régime fiscal, la fin du
 * régime simplifié pour les exercices ouverts après le 31/12/2026 (loi n° 2025-127, art. 38), et le
 * formulaire qui s'en déduit sans rien deviner.
 *
 * Ce qui est éprouvé ici sert deux chemins d'un coup : le web passe par `doUpdateProperties`, l'API
 * par le même `build()`. Une règle rangée ailleurs que dans `properties()` ne vaudrait que pour l'un
 * des deux.
 *
 * Lancement : dev/test package=financialYear file=VatSettings
 */
class VatSettingsTest extends \account\AccountingTest {

	public function init(): void {

		parent::init();

		// Créer une déclaration l'horodate au nom de l'utilisateur connecté ; en CLI il n'y en a pas
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

	}

	/**
	 * Un exercice de travail, jamais écrit : il porte ce que le POST ne poste pas — le régime fiscal
	 * et la date d'ouverture, que les contrôles lisent sur l'élément déjà enregistré.
	 */
	private function financialYear(string $taxSystem, string $startDate = '2026-01-01'): FinancialYear {

		return new FinancialYear([
			'id' => 1,
			'taxSystem' => $taxSystem,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 1 year - 1 day')),
			'plan' => FinancialYear::AGRICULTURAL,
			'vatSystem' => NULL,
			'vatFrequency' => NULL,
			// Ce que FinancialYearLib::prepareForVatSettings() pose sur un exercice sans aucun dépôt dans
			// ses dates, comme le fait la page avant le build : l'étape `covered` l'exige
			// Aucune déclaration rouverte ne garde la fréquence : l'étape `reopened` l'exige
			'eDeclarationVatReopened' => new \vat\Declaration(),
			'vatFrequencyLocked' => NULL,
			'vatFrequenciesUncut' => [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY],
			'vatOptionFinancialYear' => NULL,
			'vatOptionsFinancialYearUncut' => [FALSE, TRUE],
			'eFinancialYearPrevious' => new FinancialYear(),
			'status' => FinancialYear::OPEN,
			'closeDate' => NULL,
		]);

	}

	/** Le POST tel que la route `doUpdateVat` le reçoit : les deux propriétés, dans cet ordre. */
	private function build(FinancialYear $eFinancialYear, ?string $vatSystem, ?string $vatFrequency): \FailWatch {

		$fw = new \FailWatch();

		$eFinancialYear->build(['vatSystem', 'vatFrequency'], [
			'vatSystem' => $vatSystem,
			'vatFrequency' => $vatFrequency,
		], new \PropertyList('update'));

		return $fw;

	}

	/**
	 * La matrice complète, dans les deux sens : ce que chaque régime fiscal ouvre, et ce qu'il ferme.
	 *
	 * Parcourue plutôt qu'énumérée cas par cas : une valeur ajoutée à l'un des trois enums entre dans
	 * le parcours sans qu'on y pense, et se voit refusée tant que la matrice ne la nomme pas.
	 */
	public function testTheMatrixHoldsBothWays(): void {

		$taxSystems = FinancialYear::model()->getPropertyEnum('taxSystem');
		$vatSystems = FinancialYear::model()->getPropertyEnum('vatSystem');
		$vatFrequencies = FinancialYear::model()->getPropertyEnum('vatFrequency');

		$accepted = 0;
		$refused = 0;

		foreach($taxSystems as $taxSystem) {

			foreach($vatSystems as $vatSystem) {

				foreach($vatFrequencies as $vatFrequency) {

					$expected = (
						in_array($vatSystem, FinancialYear::getVatSystems($taxSystem), TRUE)
						and in_array($vatFrequency, FinancialYear::getVatFrequencies($vatSystem), TRUE)
					);

					$fw = $this->build($this->financialYear($taxSystem), $vatSystem, $vatFrequency);

					$this->assertEquals($expected, $fw->ok(), $taxSystem.' + '.$vatSystem.' + '.$vatFrequency);

					$expected ? $accepted++ : $refused++;

				}

			}

		}

		// Le parcours sait dire oui et non : sans les deux, une matrice qui refuserait tout passerait
		$this->assertEquals(TRUE, $accepted > 0, 'la matrice accepte au moins une combinaison');
		$this->assertEquals(TRUE, $refused > 0, 'et en refuse au moins une');

	}

	/**
	 * Une activité agricole relève du régime simplifié agricole quel que soit son plan comptable.
	 *
	 * C'est le changement de critère que le chantier apporte : le plan disait la tenue des comptes,
	 * pas l'assujettissement. Les quatre exploitants agricoles au plan général mesurés en dev
	 * recevaient une CA12 au lieu d'une CA12A.
	 */
	public function testTheAgriculturalSystemFollowsTheTaxSystemAndNotThePlan(): void {

		foreach([FinancialYear::MICRO_BA, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL] as $taxSystem) {

			$eFinancialYear = $this->financialYear($taxSystem);
			$eFinancialYear['plan'] = FinancialYear::GENERAL;

			$fw = $this->build($eFinancialYear, FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY);

			$this->assertEquals(TRUE, $fw->ok(), $taxSystem.' au plan général relève quand même du simplifié agricole');

		}

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_ENTREPRISE);
		$eFinancialYear['plan'] = FinancialYear::AGRICULTURAL;

		$fw = $this->build($eFinancialYear, FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY);

		$this->assertEquals(FALSE, $fw->ok(), 'une micro-entreprise au plan agricole ne relève pas du simplifié agricole');

	}

	/**
	 * Le simplifié agricole se déclare aussi au mois ou au trimestre, sur option (CGI, art. 1693 bis,
	 * BOI-TVA-SECT-80-30-60-20 § 110 et § 120). Le réel normal n'est jamais annuel, le réel simplifié
	 * ne l'est que.
	 */
	public function testTheFrequenciesEachSystemAllows(): void {

		$this->assertEquals(
			[FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY],
			FinancialYear::getVatFrequencies(FinancialYear::SIMPLIFIE_AGRICOLE),
			'le simplifié agricole admet les trois'
		);

		$this->assertEquals([FinancialYear::ANNUALLY], FinancialYear::getVatFrequencies(FinancialYear::REEL_SIMPLIFIE), 'le réel simplifié est annuel');
		$this->assertEquals([FinancialYear::MONTHLY, FinancialYear::QUARTERLY], FinancialYear::getVatFrequencies(FinancialYear::REEL_NORMAL), 'le réel normal ne l\'est jamais');

	}

	/**
	 * Chaque refus porte le nom de son étape : c'est ce nom qui choisit le message affiché, et un
	 * refus mal nommé remonte un message NULL qui ne s'affiche pas.
	 */
	public function testEachRefusalIsNamedAndHasItsMessage(): void {

		$cases = [
			'FinancialYear::vatSystem.allowed' => fn() => $this->build($this->financialYear(FinancialYear::MICRO_BA), FinancialYear::REEL_NORMAL, FinancialYear::QUARTERLY),
			// Une valeur de l'enum, et non une chaîne inventée : celle-ci serait refusée par le schéma
			// avant d'atteindre l'étape, et le contrôle passerait au vert pour la mauvaise raison
			'FinancialYear::vatFrequency.allowed' => fn() => $this->build($this->financialYear(FinancialYear::MICRO_ENTREPRISE), FinancialYear::REEL_NORMAL, FinancialYear::ANNUALLY),
			'FinancialYear::vatSystem.abolished' => fn() => $this->build($this->financialYear(FinancialYear::MICRO_ENTREPRISE, '2027-01-01'), FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY),
		];

		foreach($cases as $fail => $case) {

			$fw = $case();

			$this->assertEquals(FALSE, $fw->ok(), $fail.' : le refus est bien levé');
			$this->assertEquals(TRUE, $fw->has($fail), $fail.' : et porte ce nom');

			$this->assertEquals(
				TRUE,
				AlertUi::getError($fail) !== NULL,
				$fail.' : un message lui répond dans financialYear/ui/Alert.u.php, sinon le refus ne s\'affiche pas'
			);

		}

	}

	/**
	 * Une valeur hors de l'enum est refusée, et c'est le schéma qui la refuse.
	 *
	 * La matrice ci-dessus ne parcourt que des valeurs de l'enum : elle ne peut pas voir ce qu'il
	 * advient d'une valeur qui n'en est pas. Le golden master l'enregistrait pour toutes les
	 * propriétés du dépôt (`acceptsOut: false`) ; il a été supprimé le 2026-09-12 au profit d'un test
	 * de comportement du cadriciel, qui ne dit plus rien des propriétés d'une classe donnée. La
	 * preuve vit ici désormais.
	 *
	 * ⚠️ **Ce test seul ne distingue pas `addAfterCheck` de `replaceCheck`** : mesuré, une étape qui
	 * remplacerait le contrôle du schéma refuserait aussi la valeur hors enum, sous le même nom
	 * `vatSystem.check`. C'est la paire qui le dit — ici le hors-enum refusé, et dans
	 * testEachRefusalIsNamedAndHasItsMessage() le refus d'une valeur permise par le schéma mais non
	 * par la matrice, nommé `vatSystem.allowed`. Passer en `replaceCheck` fait tomber le second, pas
	 * celui-ci (101/2, les deux assertions de nom).
	 */
	public function testAValueOutsideTheEnumIsRefusedBySchema(): void {

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_BA), 'zz-hors-enum', FinancialYear::ANNUALLY);

		$this->assertEquals(FALSE, $fw->ok(), 'un régime qui n\'est pas dans l\'enum est refusé');
		$this->assertEquals(TRUE, $fw->has('FinancialYear::vatSystem.check'), 'et c\'est le schéma qui le refuse, devant nos étapes');

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_BA), FinancialYear::SIMPLIFIE_AGRICOLE, 'zz-hors-enum');

		$this->assertEquals(FALSE, $fw->ok(), 'une fréquence qui n\'est pas dans l\'enum est refusée');
		$this->assertEquals(TRUE, $fw->has('FinancialYear::vatFrequency.check'), 'et c\'est le schéma qui le refuse');

		// Le contrôle sait distinguer : la même propriété, avec une valeur de l'enum que la matrice
		// permet, passe
		$fw = $this->build($this->financialYear(FinancialYear::MICRO_BA), FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY);

		$this->assertEquals(TRUE, $fw->ok(), 'le contrôle sait dire oui : la mesure ne refuse pas tout');

	}

	/**
	 * Une propriété non postée vaut NULL, et NULL n'est dans aucune ligne de la matrice : c'est ce
	 * refus qui tient lieu d'obligation, sans étape « required » séparée.
	 */
	public function testEmptyValuesAreRefused(): void {

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_BA), NULL, NULL);

		$this->assertEquals(FALSE, $fw->ok(), 'un exercice ne peut pas rester sans régime de TVA');
		$this->assertEquals(TRUE, $fw->has('FinancialYear::vatSystem.allowed'), 'et le refus est celui de la matrice');

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_BA), FinancialYear::SIMPLIFIE_AGRICOLE, NULL);

		$this->assertEquals(FALSE, $fw->ok(), 'ni sans fréquence');
		$this->assertEquals(TRUE, $fw->has('FinancialYear::vatFrequency.allowed'), 'et le refus est celui de la matrice');

	}

	/**
	 * Le régime simplifié s'arrête aux exercices ouverts après le 31/12/2026.
	 *
	 * La seule date d'ouverture suffit à couvrir l'exercice décalé : celui qui comprend le 31/12/2026
	 * commence avant, son successeur commence après.
	 */
	public function testSimplifiedVatEndsWithTheExerciseOpenedIn2026(): void {

		$this->assertEquals('2026-12-31', \vat\VatSetting::SIMPLIFIED_END, 'la date de la loi n° 2025-127, art. 38');

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_ENTREPRISE, '2026-12-31'), FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY);
		$this->assertEquals(TRUE, $fw->ok(), 'un exercice ouvert le dernier jour permis garde le régime simplifié');

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_ENTREPRISE, '2027-01-01'), FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY);
		$this->assertEquals(FALSE, $fw->ok(), 'le lendemain, il ne l\'a plus');

		$fw = $this->build($this->financialYear(FinancialYear::MICRO_ENTREPRISE, '2027-01-01'), FinancialYear::REEL_NORMAL, FinancialYear::QUARTERLY);
		$this->assertEquals(TRUE, $fw->ok(), 'le réel normal, lui, reste ouvert');

		// Le simplifié agricole ne disparaît pas : la loi ne supprime que le régime simplifié de
		// l'article 302 septies A, pas celui de l'article 298 bis
		$fw = $this->build($this->financialYear(FinancialYear::MICRO_BA, '2030-01-01'), FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY);
		$this->assertEquals(TRUE, $fw->ok(), 'le simplifié agricole survit à 2027');

	}

	/**
	 * Le formulaire se déduit du couple, et rien d'autre : plus de plan comptable, plus de
	 * configuration de structure.
	 */
	public function testTheFormFollowsTheSystemAndTheFrequency(): void {

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_BA);

		$this->assertEquals(NULL, \vat\DeclarationLib::getCerfa($eFinancialYear), 'sans valeurs, aucun formulaire n\'est deviné');
		$this->assertEquals(NULL, \vat\DeclarationLib::getCerfa(new FinancialYear()), 'ni sur un exercice vide');

		$cases = [
			[FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY, \vat\Declaration::CA12A],
			[FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::QUARTERLY, \vat\Declaration::CA3],
			[FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::MONTHLY, \vat\Declaration::CA3],
			[FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY, \vat\Declaration::CA12],
			[FinancialYear::REEL_NORMAL, FinancialYear::QUARTERLY, \vat\Declaration::CA3],
			[FinancialYear::REEL_NORMAL, FinancialYear::MONTHLY, \vat\Declaration::CA3],
		];

		foreach($cases as [$vatSystem, $vatFrequency, $cerfa]) {

			$eFinancialYear['vatSystem'] = $vatSystem;
			$eFinancialYear['vatFrequency'] = $vatFrequency;

			$this->assertEquals($cerfa, \vat\DeclarationLib::getCerfa($eFinancialYear), $vatSystem.' + '.$vatFrequency);
			$this->assertEquals(TRUE, $eFinancialYear->hasVatSettings(), $vatSystem.' + '.$vatFrequency.' : l\'exercice est paramétré');

		}

	}

	/**
	 * Ce que le panneau propose à l'exercice suivant, sans rien écrire.
	 */
	public function testThePreparedProposalFollowsThePreviousExercise(): void {

		$ePrevious = $this->financialYear(FinancialYear::MICRO_BA, '2025-01-01');
		$ePrevious['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$ePrevious['vatFrequency'] = FinancialYear::QUARTERLY;

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_BA, '2026-01-01');
		FinancialYearLib::prepareVatForNext($eFinancialYear, $ePrevious);

		$this->assertEquals(FinancialYear::SIMPLIFIE_AGRICOLE, $eFinancialYear['vatSystem'], 'le régime de l\'exercice précédent est proposé');
		$this->assertEquals(FinancialYear::QUARTERLY, $eFinancialYear['vatFrequency'], 'sa fréquence aussi');

	}

	/**
	 * Un régime d'imposition qui n'admet pas le régime de TVA de l'exercice précédent, ainsi d'un réel agricole corrigé
	 * en réel général : le panneau propose un régime que le nouveau admet, jamais l'option qu'il montre fermée.
	 */
	public function testThePreparedProposalSkipsARegimeTheTaxSystemRefuses(): void {

		$ePrevious = $this->financialYear(FinancialYear::BA_REEL_SIMPLIFIE, '2025-01-01');
		$ePrevious['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$ePrevious['vatFrequency'] = FinancialYear::QUARTERLY;

		$eFinancialYear = $this->financialYear(FinancialYear::REEL_SIMPLIFIE_GENERAL, '2026-01-01');
		FinancialYearLib::prepareVatForNext($eFinancialYear, $ePrevious);

		$this->assertEquals(FinancialYear::REEL_NORMAL, $eFinancialYear['vatSystem'], 'le réel normal, qui admet la fréquence trimestrielle');
		$this->assertEquals(FinancialYear::QUARTERLY, $eFinancialYear['vatFrequency'], 'la fréquence de l\'exercice précédent');

	}

	/**
	 * La proposition ne touche pas la base : c'est le panneau qui l'affiche, et l'utilisateur qui la
	 * confirme. Un exercice qui se paramétrerait tout seul ne serait plus confirmé par personne.
	 */
	public function testThePreparedProposalWritesNothing(): void {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			$this->assertEquals(TRUE, FALSE, 'la structure de référence #'.static::STRUCTURE.' n\'a pas d\'exercice ouvert : la proposition est inéprouvable');
			return;
		}

		$before = FinancialYear::model()->select(['vatSystem', 'vatFrequency'])->whereId($eFinancialYear)->get();

		// Préparé comme la page le prépare avant toute proposition
		$eFinancialYearPrepared = FinancialYearLib::prepareForVatSettings(
			\structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get(),
			clone $eFinancialYear
		);
		$eFinancialYearPrepared['vatSystem'] = NULL;
		$eFinancialYearPrepared['vatFrequency'] = NULL;

		FinancialYearLib::prepareVatForNext($eFinancialYearPrepared, new FinancialYear());

		$after = FinancialYear::model()->select(['vatSystem', 'vatFrequency'])->whereId($eFinancialYear)->get();

		$this->assertEquals($before['vatSystem'], $after['vatSystem'], 'le régime en base n\'a pas bougé');
		$this->assertEquals($before['vatFrequency'], $after['vatFrequency'], 'la fréquence non plus');

	}

	/**
	 * En 2027, la proposition change d'elle-même : sans cela le panneau proposerait un régime que son
	 * propre contrôle refuse, et l'utilisateur devrait deviner par quoi le remplacer.
	 */
	public function testThePreparedProposalAppliesTheRuleOf2027(): void {

		$ePrevious = $this->financialYear(FinancialYear::MICRO_ENTREPRISE, '2026-01-01');
		$ePrevious['vatSystem'] = FinancialYear::REEL_SIMPLIFIE;
		$ePrevious['vatFrequency'] = FinancialYear::ANNUALLY;

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_ENTREPRISE, '2027-01-01');
		FinancialYearLib::prepareVatForNext($eFinancialYear, $ePrevious);

		$this->assertEquals(FinancialYear::REEL_NORMAL, $eFinancialYear['vatSystem'], 'le réel simplifié n\'est plus proposé');
		$this->assertEquals(FinancialYear::QUARTERLY, $eFinancialYear['vatFrequency'], 'et la fréquence trimestrielle avec lui');
		$this->assertEquals(FinancialYear::REEL_SIMPLIFIE, $eFinancialYear['vatSystemPrevious'], 'le régime écarté est gardé pour que le panneau le nomme');

		// Ce que la proposition rend doit passer son propre contrôle, sinon le panneau propose un refus
		$fw = $this->build($eFinancialYear, $eFinancialYear['vatSystem'], $eFinancialYear['vatFrequency']);
		$this->assertEquals(TRUE, $fw->ok(), 'la proposition de 2027 est acceptée par build()');

	}

	/**
	 * Un exercice déjà paramétré n'est pas réécrit par la proposition : c'est le sien qui s'affiche.
	 */
	public function testThePreparedProposalDoesNotOverwriteWhatIsSet(): void {

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_BA);
		$eFinancialYear['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = FinancialYear::MONTHLY;

		$ePrevious = $this->financialYear(FinancialYear::MICRO_BA, '2025-01-01');
		$ePrevious['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$ePrevious['vatFrequency'] = FinancialYear::ANNUALLY;

		FinancialYearLib::prepareVatForNext($eFinancialYear, $ePrevious);

		$this->assertEquals(FinancialYear::MONTHLY, $eFinancialYear['vatFrequency'], 'l\'exercice garde ce qu\'il porte');

	}

	/**
	 * Règle A : un exercice qui a ses réglages ne les change plus dès qu'une déclaration déposée tombe
	 * dans ses dates. Un exercice sans réglages se paramètre une fois, même touché par un dépôt.
	 *
	 * Les valeurs que la page pose sont exigées : sans elles, un appelant qui les oublie obtiendrait un
	 * verdict silencieusement faux au lieu d'une erreur.
	 */
	public function testTheSettingsFreezeOnceADeclarationIsFiled(): void {

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_BA, '2026-01-01');
		$eFinancialYear['status'] = FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;
		$eFinancialYear['hasVat'] = TRUE;
		$eFinancialYear['hasDeclared'] = FALSE;

		$this->assertEquals(TRUE, $eFinancialYear->acceptUpdateVat(), 'sans réglages ni dépôt : le premier paramétrage est ouvert');

		$eFinancialYear['hasDeclared'] = TRUE;
		$this->assertEquals(TRUE, $eFinancialYear->acceptUpdateVat(), 'sans réglages, un dépôt à cheval n\'empêche pas le premier paramétrage');

		$eFinancialYear['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = FinancialYear::QUARTERLY;
		$eFinancialYear['hasDeclared'] = FALSE;
		$this->assertEquals(TRUE, $eFinancialYear->acceptUpdateVat(), 'avec ses réglages mais sans dépôt : le changement reste ouvert');

		$eFinancialYear['hasDeclared'] = TRUE;
		$this->assertEquals(FALSE, $eFinancialYear->acceptUpdateVat(), 'avec ses réglages et un dépôt dans ses dates : gelé');

		$eFinancialYear['hasDeclared'] = FALSE;
		$eFinancialYear['hasVat'] = FALSE;
		$this->assertEquals(FALSE, $eFinancialYear->acceptUpdateVat(), 'un exercice sans TVA n\'a pas de régime à choisir');

		$eFinancialYear['hasVat'] = TRUE;
		$eFinancialYear['status'] = FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2027-01-31';
		$this->assertEquals(FALSE, $eFinancialYear->acceptUpdateVat(), 'un exercice clos ne se redécoupe plus');

	}

	/**
	 * L'écran pose les deux questions d'un coup, et non l'état seul : sans assertUpdateVat(), il
	 * proposerait une entrée de menu que la route refuserait ensuite.
	 *
	 * Les assert* du cadriciel sont déclarés un par un (framework/core/Data.php:2001) : aucun ne se
	 * devine d'un accept*, et l'appel d'un assert* manquant ne se voit qu'à l'écran — c'est ce qui
	 * est arrivé le 12/09/2026 sur le menu de la déclaration.
	 */
	public function testTheScreenAsksBothQuestions(): void {

		$this->assertEquals(TRUE, method_exists(FinancialYear::class, 'assertUpdateVat'), 'assertUpdateVat() existe, sinon l\'écran lève');

		$eFinancialYear = $this->financialYear(FinancialYear::MICRO_BA, '2026-01-01');
		$eFinancialYear['status'] = FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2027-01-31';
		$eFinancialYear['hasVat'] = TRUE;
		$eFinancialYear['hasDeclared'] = FALSE;

		$this->assertEquals(FALSE, $eFinancialYear->assertUpdateVat(), 'ce que l\'état refuse, l\'écran ne le propose pas');

	}

	/**
	 * Le brouillon de l'exercice part avec le changement, dans la même transaction.
	 *
	 * Ses bornes ne sont plus celles d'aucune période, et il ne porte que des valeurs recalculées à
	 * la prochaine visite. Une déclaration déposée, elle, garde sa place.
	 */
	public function testChangingTheSettingsDeletesTheDrafts(): void {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			$this->assertEquals(TRUE, FALSE, 'la structure de référence #'.static::STRUCTURE.' n\'a pas d\'exercice ouvert : le changement est inéprouvable');
			return;
		}

		$eDraft = new \vat\Declaration([
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'limit' => $eFinancialYear['endDate'],
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => \vat\Declaration::CA12,
			'financialYear' => $eFinancialYear,
			'data' => [],
		]);

		\vat\DeclarationLib::create($eDraft);

		$this->assertEquals(1, \vat\DeclarationLib::getDraftsByFinancialYear($eFinancialYear)->count(), 'le brouillon est bien posé');

		$eFinancialYear['eOld'] = clone $eFinancialYear;
		$eFinancialYear['nOperation'] = 0;
		$eFinancialYear['vatSystem'] = FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = FinancialYear::QUARTERLY;

		FinancialYearLib::update($eFinancialYear, ['vatSystem', 'vatFrequency']);

		$this->assertEquals(0, \vat\DeclarationLib::getDraftsByFinancialYear($eFinancialYear)->count(), 'le changement a emporté le brouillon');

	}

	/**
	 * Une écriture qui ne touche pas la TVA laisse les brouillons en place : la suppression suit le
	 * changement, elle ne suit pas l'enregistrement.
	 */
	public function testAnotherChangeLeavesTheDraftsAlone(): void {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			$this->assertEquals(TRUE, FALSE, 'la structure de référence #'.static::STRUCTURE.' n\'a pas d\'exercice ouvert : le changement est inéprouvable');
			return;
		}

		$eDraft = new \vat\Declaration([
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'limit' => $eFinancialYear['endDate'],
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => \vat\Declaration::CA12,
			'financialYear' => $eFinancialYear,
			'data' => [],
		]);

		\vat\DeclarationLib::create($eDraft);

		$eFinancialYear['eOld'] = clone $eFinancialYear;
		$eFinancialYear['nOperation'] = 0;

		FinancialYearLib::update($eFinancialYear, ['legalCategory']);

		$this->assertEquals(1, \vat\DeclarationLib::getDraftsByFinancialYear($eFinancialYear)->count(), 'le brouillon est resté');

	}

	/**
	 * Un brouillon ne gèle rien : seule une déclaration déposée tombe dans les dates que la règle A lit.
	 */
	public function testADraftDoesNotFreezeTheSettings(): void {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			$this->assertEquals(TRUE, FALSE, 'la structure de référence #'.static::STRUCTURE.' n\'a pas d\'exercice ouvert : la règle est inéprouvable');
			return;
		}

		$eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		$before = FinancialYearLib::prepareForVatSettings($eStructure, clone $eFinancialYear)['hasDeclared'];

		\vat\DeclarationLib::create(new \vat\Declaration([
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'limit' => $eFinancialYear['endDate'],
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => \vat\Declaration::CA12,
			'financialYear' => $eFinancialYear,
			'data' => [],
		]));

		$this->assertEquals($before, FinancialYearLib::prepareForVatSettings($eStructure, clone $eFinancialYear)['hasDeclared'], 'un brouillon ne gèle pas les réglages');

		\vat\DeclarationLib::create(new \vat\Declaration([
			'from' => $eFinancialYear['startDate'],
			'to' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 1 day')),
			'limit' => $eFinancialYear['endDate'],
			'status' => \vat\Declaration::DECLARED,
			'cerfa' => \vat\Declaration::CA12,
			'financialYear' => $eFinancialYear,
			'data' => [],
		]));

		$this->assertEquals(TRUE, FinancialYearLib::prepareForVatSettings($eStructure, clone $eFinancialYear)['hasDeclared'], 'une déclaration déposée, elle, tombe dans ses dates');

	}

}
?>
