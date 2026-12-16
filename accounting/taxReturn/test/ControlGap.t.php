<?php
namespace taxReturn;

/**
 * Chaque écart que rend la liasse d'une structure est classé en contrôle bloquant ou en alerte (R110).
 *
 * Les écarts naissent dans cinq Libs (`TaxReturnLib::getGaps()`, celles des immobilisations et des
 * provisions, puis `refreshEntries()` pour la section B, la page 1 et les parts), ceux de la 2033 dans
 * `refreshEntries2033()` et ceux de la 2143 dans `getData2143()` et `refreshEntries2143()`. La 2033 et la
 * 2143 se calculent aussi sur la structure individuelle du décor, et leurs clés d'écart sont, comme les
 * autres, toujours toutes présentes. Rien ne rappelle à
 * celui qui en ajoute un dans six mois que la liste de `ControlLib::CONTROLS` est fermée :
 * sans elle, son écart ne s'afficherait nulle part, les contrôles ayant remplacé le bloc d'écarts.
 *
 * Les deux sens sont tenus :
 * - un écart que `CONTROLS` ne classe pas échoue en se nommant ;
 * - un contrôle qui n'est ni un écart ni déclaré dans `WITHOUT_GAP` échoue aussi, comme une
 *   déclaration de `WITHOUT_GAP` devenue un écart.
 *
 * Les écarts ne se lisent que sur une liasse calculée, donc sur la base d'une structure : ce test
 * n'est pas une sentinelle, qui ne lit que les sources du dépôt (conseil des gardiens,
 * `2026-09-28-rythme-des-tests`, piste 2). La partie qui ne lit que les constantes, ce qui fonde
 * chaque bloquant, reste dans `ControlSentinel.t.php`.
 *
 * Les clés des écarts sont toujours toutes présentes, un écart absent valant `[]` ou `0` : l'exercice le
 * plus récent de F1, la structure comptable du décor (`FixtureLib`), les donne donc toutes, quelles que
 * soient ses écritures. La
 * base est lue sans migration, le test n'écrit rien. Un écart entre les listes ne se corrige donc
 * jamais dans les données de la structure : c'est toujours `CONTROLS` ou `WITHOUT_GAP` qui se
 * reprend, et chaque message le dit.
 *
 * Lancement : dev/test package=taxReturn file=ControlGap
 */
class ControlGapTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	public function testEveryGapIsClassified(): void {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		// `assertTrue()` rend un booléen et n'interrompt pas : sans ce retour, l'inventaire continue
		// sur un élément vide et rend une trace de cadriciel à la place du nom qu'il devait donner.
		if($this->assertTrue($eStructure->notEmpty(), 'F1 est introuvable : c\'est le décor qui manque à cette base, rejouer structure/configure/fixtureAi write=1') === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		if($this->assertTrue($eFinancialYear->notEmpty(), 'F1 n\'a plus d\'exercice, alors que le décor lui en déclare un (FixtureLib::DECOR) : rejouer structure/configure/fixtureAi write=1, sans rien écrire à la main dans la base partagée') === FALSE) {
			return;
		}

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

		$gaps2143 = array_keys(TaxReturnLib::getData2143($eStructure, $eFinancialYear, TRUE, $ancillary)['gaps']);

		$gaps = array_values(array_unique(array_merge(
			array_keys(TaxReturnLib::getData($eStructure, $eFinancialYear, TRUE, $ancillary)['gaps']),
			array_keys(TaxReturnLib::getData2033($eStructure, $eFinancialYear, TRUE)['gaps']),
			$gaps2143
		)));
		$controls = array_keys(ControlLib::CONTROLS);
		$withoutGap = array_keys(ControlLib::WITHOUT_GAP);

		$unclassified = array_diff($gaps, $controls);
		$this->assertEquals([], array_values($unclassified), 'écarts que ControlLib::CONTROLS ne classe pas, c\'est CONTROLS qui se corrige (classer chacun en bloquant ou en alerte, avec son texte dans ControlUi) : '.implode(', ', $unclassified));

		$orphans = array_diff($controls, $gaps, $withoutGap);
		$this->assertEquals([], array_values($orphans), 'contrôles qui ne sont ni un écart ni déclarés dans WITHOUT_GAP, c\'est la déclaration qui se corrige (retirer le contrôle de CONTROLS, ou le déclarer dans WITHOUT_GAP s\'il ne naît d\'aucun écart) : '.implode(', ', $orphans));

		$stale = array_intersect($withoutGap, $gaps);
		$this->assertEquals([], array_values($stale), 'contrôles déclarés sans écart alors que l\'écart existe, c\'est WITHOUT_GAP qui se corrige (retirer ces contrôles de la liste) : '.implode(', ', $stale));

		$undeclared = array_diff($withoutGap, $controls);
		$this->assertEquals([], array_values($undeclared), 'déclarations de WITHOUT_GAP absentes de CONTROLS, c\'est WITHOUT_GAP qui se corrige (retirer ces déclarations) : '.implode(', ', $undeclared));

		// La 2143 se mesure seule : un contrôle né d'un écart qu'elle ne pose pas se déclare dans FORM_2143_WITHOUT,
		// sans quoi il manquerait au feuillet sans que rien ne le dise
		$fromGap = array_diff($controls, $withoutGap);
		$without2143 = array_keys(ControlLib::FORM_2143_WITHOUT);

		$missing2143 = array_diff($fromGap, $gaps2143, $without2143);
		$this->assertEquals([], array_values($missing2143), 'contrôles nés d\'un écart que getData2143() ne pose pas, c\'est la 2143 qui se corrige (poser l\'écart, ou le déclarer dans ControlLib::FORM_2143_WITHOUT avec sa raison) : '.implode(', ', $missing2143));

		$stale2143 = array_intersect($without2143, $gaps2143);
		$this->assertEquals([], array_values($stale2143), 'contrôles déclarés dans FORM_2143_WITHOUT alors que la 2143 pose leur écart, c\'est FORM_2143_WITHOUT qui se corrige (retirer ces contrôles de la liste) : '.implode(', ', $stale2143));

		$undeclared2143 = array_diff($without2143, $fromGap);
		$this->assertEquals([], array_values($undeclared2143), 'déclarations de FORM_2143_WITHOUT qui ne sont pas des contrôles nés d\'un écart, c\'est FORM_2143_WITHOUT qui se corrige (retirer ces déclarations) : '.implode(', ', $undeclared2143));

	}

}
?>
