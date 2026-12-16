<?php
namespace learning;

/**
 * Le calcul du diagnostic de positionnement, porté du script de C4C Consulting (version 14) : les quatre
 * profils de la planche du 2026-12-13, dont les attendus sont ceux que leur script rend sur les mêmes
 * réponses, puis les seuils un par un.
 *
 * Aucune base : le calcul ne lit que les réponses.
 *
 * Lancement : dev/test package=learning file=Diagnostic
 */
class DiagnosticTest extends \Test {

	// Les réponses fictives de la planche, rang de l'option choisie (`source/profils.json`).
	const PROFILES = [
		'niveau1' => ['Q1a' => 0, 'Q1b' => 1, 'Q1c' => 2, 'Q3' => 1, 'Q4' => [2], 'TB' => 1, 'Q7' => [1, 0, 1, 1, 1], 'VM' => 1, 'V2' => 0, 'TB2' => 1, 'Q5' => [0, 2]],
		'niveau2' => ['Q1a' => 0, 'Q1b' => 3, 'Q1c' => 0, 'Q3' => 3, 'Q4' => [2, 3, 4, 7], 'TB' => 2, 'Q7' => [2, 2, 2, 2, 2], 'VM' => 1, 'V2' => 2, 'TB2' => 1, 'QA' => [2, 1, 2, 2, 1, 1], 'V7' => 1, 'Q5' => [3, 5]],
		'concertation' => ['Q1a' => 1, 'Q1b' => 2, 'Q1c' => 5, 'Q3' => 2, 'Q4' => [2, 3, 4], 'TB' => 1, 'Q7' => [2, 2, 2, 2, 2], 'VM' => 1, 'V2' => 2, 'TB2' => 1, 'QA' => [0, 0, 1, 0, 1, 0], 'V7' => 0, 'Q5' => [1, 2]],
		'echange' => ['Q1a' => 0, 'Q1b' => 2, 'Q1c' => 3, 'Q3' => 2, 'Q4' => [2, 3], 'TB' => 0, 'Q7' => [2, 2, 2, 2, 2], 'VM' => 1, 'V2' => 2, 'TB2' => 0, 'QA' => [1, 1, 2, 1, 1, 1], 'V7' => 1, 'Q5' => [1, 3]],
	];

	// Ce que leur script rend sur ces réponses (`source/resultats.json`, calculé par `source/harness.js`).
	const EXPECTED = [
		'niveau1' => ['result' => Diagnostic::LEVEL_1, 'level' => 1, 'call' => FALSE, 'concertation' => FALSE, 'band' => 'intermediate', 'prerequisite' => 37, 'advanced' => FALSE, 'gate' => FALSE, 'basic' => FALSE, 'mastery' => 0, 'beyond' => FALSE, 'spreadsheet' => 'confirmed', 'undiscovered' => ['pil'], 'flags' => [], 'domains' => ['doc' => 25, 'tre' => 50, 'mar' => 75, 'cout' => NULL, 'fin' => NULL, 'sim' => NULL, 'pil' => 0]],
		'niveau2' => ['result' => Diagnostic::LEVEL_2, 'level' => 2, 'call' => FALSE, 'concertation' => FALSE, 'band' => 'solid', 'prerequisite' => 100, 'advanced' => TRUE, 'gate' => TRUE, 'basic' => TRUE, 'mastery' => 80, 'beyond' => FALSE, 'spreadsheet' => 'confirmed', 'undiscovered' => [], 'flags' => [], 'domains' => ['doc' => 100, 'tre' => 100, 'mar' => 100, 'cout' => 100, 'fin' => 75, 'sim' => 100, 'pil' => 71]],
		'concertation' => ['result' => Diagnostic::CONCERTATION, 'level' => 1, 'call' => TRUE, 'concertation' => TRUE, 'band' => 'concertation', 'prerequisite' => 95, 'advanced' => TRUE, 'gate' => TRUE, 'basic' => TRUE, 'mastery' => 13, 'beyond' => FALSE, 'spreadsheet' => 'confirmed', 'undiscovered' => ['fin', 'sim'], 'flags' => ['needsBasic'], 'domains' => ['doc' => 92, 'tre' => 100, 'mar' => 100, 'cout' => 50, 'fin' => 0, 'sim' => 0, 'pil' => 43]],
		'echange' => ['result' => Diagnostic::CALL, 'level' => 2, 'call' => TRUE, 'concertation' => FALSE, 'band' => 'solid', 'prerequisite' => 100, 'advanced' => TRUE, 'gate' => TRUE, 'basic' => TRUE, 'mastery' => 67, 'beyond' => FALSE, 'spreadsheet' => 'fragile', 'undiscovered' => [], 'flags' => [], 'domains' => ['doc' => 92, 'tre' => 100, 'mar' => 100, 'cout' => 100, 'fin' => 50, 'sim' => 80, 'pil' => 43]],
	];

	const STEPS_BASE = ['Q1', 'Q3', 'Q4', 'TB', 'Q7', 'VM', 'V2', 'TB2', 'Q5'];

	public function testProfiles(): void {

		foreach(self::PROFILES as $name => $answers) {

			$computed = DiagnosticLib::compute($answers);
			$computed['spreadsheet'] = $computed['spreadsheet']['level'];

			foreach(self::EXPECTED[$name] as $key => $expected) {
				$this->assertEquals($expected, $computed[$key], $name.', '.$key);
			}

			$this->assertEquals(
				self::EXPECTED[$name]['advanced'] ? DiagnosticLib::STEPS : self::STEPS_BASE,
				DiagnosticLib::getSteps($answers),
				$name.', étapes vues'
			);

		}

	}

	/**
	 * Les réponses postées passent par `readAnswers()` sans rien perdre, et une valeur hors des options
	 * s'écarte.
	 */
	public function testReadAnswers(): void {

		foreach(self::PROFILES as $name => $answers) {

			$posted = array_map(fn($value) => is_array($value) ? array_map(strval(...), $value) : (string)$value, $answers);
			$read = Diagnostic::readAnswers($posted);

			foreach($answers as $key => $value) {
				$this->assertEquals($value, $read[$key], $name.', '.$key.' relu');
			}

			$this->assertEquals(self::EXPECTED[$name]['result'], DiagnosticLib::compute($read)['result'], $name.', résultat après lecture');

		}

		$read = Diagnostic::readAnswers(['Q3' => '9', 'VM' => 'a', 'Q4' => ['1', '42'], 'Q4other' => 'Un cahier', 'Q7' => ['0', '3']]);

		$this->assertEquals(NULL, $read['Q3'], 'rang hors des options');
		$this->assertEquals(NULL, $read['VM'], 'rang non numérique');
		$this->assertEquals([1], $read['Q4'], 'une option inconnue sort de la liste');
		$this->assertEquals(NULL, $read['Q4other'], 'le texte libre suit la case Autre');
		$this->assertEquals([0, NULL, NULL, NULL, NULL], $read['Q7'], 'un cran hors des trois');

	}

	/**
	 * Une étape se valide avec celles qui la précèdent ; QA n'existe pas pour qui n'a pas le socle.
	 */
	public function testAnsweredUntil(): void {

		$answers = self::PROFILES['niveau2'];

		$this->assertTrue(DiagnosticLib::isAnsweredUntil($answers, 'Q5'), 'profil complet');

		$this->assertFalse(DiagnosticLib::isAnsweredUntil(['Q4' => [0, 2]] + $answers, 'Q4'), 'aucun outil et un outil ensemble');
		$this->assertFalse(DiagnosticLib::isAnsweredUntil(['Q5' => [0, 1, 2]] + $answers, 'Q5'), 'trois préoccupations');
		$this->assertFalse(DiagnosticLib::isAnsweredUntil(['Q7' => [2, 2, NULL, 2, 2]] + $answers, 'Q5'), 'une ligne de la grille manque');
		$this->assertTrue(DiagnosticLib::isAnsweredUntil(['Q5' => NULL] + $answers, 'V7'), 'Q5 se répond après V7');

		$this->assertFalse(DiagnosticLib::isAnsweredUntil(self::PROFILES['niveau1'], 'QA'), 'QA hors des étapes du niveau 1');

	}

	/**
	 * Les seuils un par un : l'ouverture de QA à 60 %, le niveau 2 direct à 75 % avec V2 à 2 au moins, la
	 * règle bloquante du socle, le bonus de V7, le tableur fragile et les seuils d'« Acquis ».
	 */
	public function testThresholds(): void {

		// Prérequis : VM 2 + V2 3 = 100 % de connaissances, grille pleine 100 %, Q3 3 + Q4 3 = 100 %.
		$full = self::PROFILES['niveau2'];

		// Les réponses sont des rangs d'option, pas des points : V2 au rang 1 vaut 2 points, au rang 2 en vaut 3.
		// Prérequis au-dessus de 60 % sans le socle : VM à 0 point et V2 à 3 (60 % de connaissances), grille pleine
		// (100 %), pratiques 0 % (Q3 0, Q4 sans outil), soit 0,6 × 60 + 0,25 × 100 = 61. « Comparer ses marges »
		// tombe à 50 % (VM 0 sur 2, une ligne de la grille à 2 sur 2) : ni socle ni QA.
		$gate = ['Q3' => 0, 'Q4' => [0], 'VM' => 0, 'V2' => 2] + $full;
		$this->assertEquals(61.0, round(DiagnosticLib::getPrerequisiteParts($gate)['score'], 6), 'score au-dessus du seuil d\'échange');
		$this->assertFalse(DiagnosticLib::isBasicAcquired($gate), 'marges à 50 %');
		$this->assertFalse(DiagnosticLib::isGateOpen($gate), 'pas de QA sans le socle, même à 61 %');

		// La porte refermée efface les réponses de QA et V7, que le retour en arrière laissait dans le formulaire.
		$read = Diagnostic::readAnswers($gate);
		$this->assertEquals([NULL, NULL, NULL, NULL, NULL, NULL], $read['QA'], 'QA effacée, porte fermée');
		$this->assertEquals(NULL, $read['V7'], 'V7 effacée, porte fermée');
		$this->assertEquals($full['QA'], Diagnostic::readAnswers($full)['QA'], 'QA gardée, porte ouverte');

		// Tant que les bases ne sont pas toutes répondues, la porte n'est pas encore jugée : rien ne s'efface.
		$this->assertEquals($full['QA'], Diagnostic::readAnswers(['V2' => NULL] + $full)['QA'], 'QA gardée avant la fin des bases');

		// Socle : doc = Q3 (sur 3) + V2 (sur 3) + trois lignes de la grille (sur 6), sur 12. 9 sur 12 = 75 %, acquis.
		$doc75 = ['Q3' => 1, 'V2' => 1] + $full;
		$this->assertTrue(DiagnosticLib::isBasicAcquired($doc75), '75 % exactement reste acquis');
		$doc67 = ['Q3' => 0, 'V2' => 1] + $full;
		$this->assertFalse(DiagnosticLib::isBasicAcquired($doc67), '67 % ne l\'est pas pour une base');

		// V2 à 2 points : socle acquis (75 %), prérequis 0,6 × 80 + 25 + 10 = 83 ; V2 sous 3 n'empêche pas le niveau 2.
		$this->assertEquals(Diagnostic::LEVEL_2, DiagnosticLib::compute($doc75)['result'], 'V2 à 2 suffit au niveau 2 direct');

		// V2 à 0 point et Q3 à 2 : 0,6 × 40 + 25 + 12,5 = 61,5, mais « Lire ses documents comptables » tombe à
		// 8 sur 12 : règle bloquante, niveau 1 « bases à consolider ».
		$blocked = DiagnosticLib::compute(['Q3' => 2, 'V2' => 0] + $full);
		$this->assertEquals(Diagnostic::LEVEL_1, $blocked['result'], 'règle bloquante');
		$this->assertEquals('consolidate', $blocked['band'], 'au-dessus de 60 % mais sans le socle');
		$this->assertEquals([FALSE, FALSE], [$blocked['basic'], $blocked['gate']], 'ni socle ni QA');

		// Le bonus de V7 : 10 points, posé seulement aux candidats au niveau 2. VM 1 et V2 2 (80 %), grille
		// à 9 sur 10 (90 %), Q3 1 et Q4 à 0 point (17 %) : 48 + 22,5 + 2,5 = 73, socle acquis à 75 %.
		$bonus = ['Q3' => 1, 'Q4' => [2], 'Q7' => [2, 2, 2, 2, 1], 'VM' => 1, 'V2' => 1, 'V7' => 1] + $full;
		$withBonus = DiagnosticLib::compute($bonus);
		$withoutBonus = DiagnosticLib::compute(['V7' => 0] + $bonus);
		$this->assertEquals(10, $withBonus['prerequisite'] - $withoutBonus['prerequisite'], 'V7 réussie ajoute 10 points');

		// Entre 60 et 74 % avec le socle : niveau 2 après échange.
		$this->assertEquals(Diagnostic::CALL, $withoutBonus['result'], sprintf('prérequis %d %% : niveau 2 après échange', $withoutBonus['prerequisite']));

		// Le tableur fragile change un niveau 2 direct en niveau 2 après échange.
		$fragile = DiagnosticLib::compute(['TB' => 0, 'TB2' => 0] + $full);
		$this->assertEquals('fragile', $fragile['spreadsheet']['level'], 'déclare peu et ne trouve pas');
		$this->assertEquals(Diagnostic::CALL, $fragile['result'], 'tableur fragile');
		$this->assertEquals('check', DiagnosticLib::getSpreadsheet(['TB' => 0, 'TB2' => 1] + $full)['level'], 'trouve sans le déclarer');
		$this->assertEquals('check', DiagnosticLib::getSpreadsheet(['TB' => 2, 'TB2' => 0] + $full)['level'], 'déclare sans trouver');

		// Les états d'un domaine.
		$this->assertEquals('acquired', Diagnostic::getStatus('doc', 75), 'base à 75 %');
		$this->assertEquals('building', Diagnostic::getStatus('doc', 74), 'base à 74 %');
		$this->assertEquals('acquired', Diagnostic::getStatus('fin', 67), 'niveau 2 à 67 %');
		$this->assertEquals('building', Diagnostic::getStatus('fin', 66), 'niveau 2 à 66 %');
		$this->assertEquals('building', Diagnostic::getStatus('fin', 34), '34 % en construction');
		$this->assertEquals('discover', Diagnostic::getStatus('fin', 33), '33 % à découvrir');

		// Sous 35 % : très débutant.
		$beginner = DiagnosticLib::compute(['Q3' => 0, 'Q4' => [0], 'TB' => 0, 'Q7' => [0, 0, 0, 0, 0], 'VM' => 0, 'V2' => 0, 'TB2' => 0, 'Q5' => [0]] + $full);
		$this->assertEquals(['beginner', 0], [$beginner['band'], $beginner['prerequisite']], 'tout à zéro');
		$this->assertEquals([], $beginner['flags'], 'aucune alerte sans « Je ne sais pas » ni écart');
		$this->assertTrue(in_array('dontKnow', DiagnosticLib::compute(['VM' => 3, 'V2' => 4] + $full)['flags'], TRUE), 'deux « Je ne sais pas »');

	}

	/**
	 * Le statut d'inscription que Q1 préremplit.
	 */
	public function testTrainee(): void {

		$expected = [0 => DateEnrollment::FARMER, 1 => DateEnrollment::FARMER, 2 => DateEnrollment::FARMER, 3 => DateEnrollment::FARMER, 4 => DateEnrollment::SOLIDARITY, 5 => DateEnrollment::PROJECT, 6 => NULL];

		foreach($expected as $situation => $trainee) {
			$this->assertEquals($trainee, DiagnosticLib::getTrainee(new Diagnostic(['id' => 1, 'answers' => ['Q1a' => $situation]])), 'situation '.$situation);
		}

		$this->assertEquals(NULL, DiagnosticLib::getTrainee(new Diagnostic()), 'sans diagnostic');

	}

}
?>
