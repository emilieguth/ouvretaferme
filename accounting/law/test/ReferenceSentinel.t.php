<?php
namespace law;

/**
 * Chaque texte de droit que le dépôt cite a-t-il son entrée au registre, avec une version lue ?
 *
 * Le registre (`ReferenceLib::REFERENCES`) est ce que la veille compare chaque semaine aux versions en
 * vigueur. Une citation qui n'y est pas échappe à la veille : le texte peut changer sans que personne
 * le sache. Cette sentinelle compare les citations relevées par `CitationLib` au registre : la
 * citation nouvelle se déclare. Le code fait foi : c'est le registre qui se corrige.
 *
 * L'autre sens, l'entrée que plus rien ne cite, est tenu par la veille (`\lawWatch\WatchLib::getUncited()`,
 * décidé le 2026-11-29) : les articles d'aide citent des textes depuis une formation de l'e-learning,
 * que seule la veille lit sur la page publiée.
 *
 * Inventaire seulement, aucun appel réseau : la version d'une entrée nouvelle se lit sur Légifrance
 * ou au BOFIP.
 *
 * Lancement : dev/test package=law file=ReferenceSentinel
 */
class ReferenceSentinelTest extends \Test {

	public function testEveryCitationIsRegistered(): void {

		$citations = CitationLib::getAll();

		$this->assertTrue(isset($citations['CGI 74']), 'le relevé lit les citations du dépôt, sinon il ne vérifie rien (« article 74 du CGI » est cité dans accounting/financialYear/lib/EntryBalance.l.php)');

		$found = [];

		foreach($citations as $key => $files) {
			if(isset(ReferenceLib::REFERENCES[$key]) === FALSE) {
				$found[] = $key.' ('.implode(', ', $files).')';
			}
		}

		$this->assertEquals([], $found, 'texte cité sans entrée au registre : relire sa version en vigueur, puis la recopier dans ReferenceLib::REFERENCES : '.implode(', ', $found));

	}

	public function testNoReplacedTextIsCited(): void {

		$found = [];

		foreach(ReferenceLib::getReplaced(CitationLib::getAll(), \Clock::date()) as $key => $replacement) {
			$found[] = $key.' remplacé par '.implode(', ', $replacement['replacedBy']).' depuis le '.$replacement['replacedAt'].' ('.implode(', ', $replacement['files']).')';
		}

		$this->assertEquals([], $found, 'texte cité après le jour où le code doit citer son remplaçant : réécrire chaque citation d\'après le texte du remplaçant, puis porter le remplaçant au registre à la place : '.implode(' · ', $found));

	}

	public function testEveryEntryIsWellFormed(): void {

		$wrong = [];

		foreach(ReferenceLib::REFERENCES as $key => $reference) {

			if(isset($reference['article'])) {
				if(isset(ReferenceLib::REFERENCES[$reference['article']]) === FALSE or isset(ReferenceLib::REFERENCES[$reference['article']]['article'])) {
					$wrong[] = $key.' renvoie à '.$reference['article'].', qui n\'est pas une entrée porteuse de version';
				}
				continue;
			}

			if(isset($reference['transcribed'])) {
				continue;
			}

			$valid = match(ReferenceLib::getSource($key)) {
				ReferenceLib::BOFIP, ReferenceLib::ANC => preg_match('/^\d{4}-\d{2}-\d{2}$/', $reference['version'] ?? '') === 1,
				ReferenceLib::JORF => TRUE,
				ReferenceLib::LEGIFRANCE => str_starts_with($key, 'LEGI') or preg_match('/^LEGIARTI\d{12}$/', $reference['version'] ?? '') === 1,
			};

			if($valid === FALSE) {
				$wrong[] = $key.' sans version lisible';
			}

			if(array_key_exists('checkedAt', $reference) === FALSE and ReferenceLib::getSource($key) !== ReferenceLib::JORF) {
				$wrong[] = $key.' sans checkedAt';
			}

			if(isset($reference['next']) and preg_match('/^LEGIARTI\d{12}$/', $reference['next']) !== 1) {
				$wrong[] = $key.' : next n\'est pas un identifiant LEGIARTI';
			}

			if(isset($reference['historical']) and str_starts_with($key, 'LEGIARTI') === FALSE) {
				$wrong[] = $key.' : historical ne vaut que pour un identifiant LEGIARTI cité tel quel';
			}

			if(isset($reference['repealedAt']) and preg_match('/^\d{4}-\d{2}-\d{2}$/', $reference['repealedAt']) !== 1) {
				$wrong[] = $key.' : repealedAt n\'est pas une date';
			}

			if(isset($reference['replacedBy']) !== isset($reference['replacedAt'])) {
				$wrong[] = $key.' : replacedBy et replacedAt vont ensemble';
			}

			if(isset($reference['replacedAt']) and preg_match('/^\d{4}-\d{2}-\d{2}$/', $reference['replacedAt']) !== 1) {
				$wrong[] = $key.' : replacedAt n\'est pas une date';
			}

			foreach($reference['replacedBy'] ?? [] as $replacement) {
				if(ReferenceLib::getSource($replacement) !== ReferenceLib::LEGIFRANCE or preg_match('/^(?:'.implode('|', array_map('preg_quote', array_keys(CitationLib::CODES))).')(?: annexe (?:IV|I{1,3}))? \S/', $replacement) !== 1) {
					$wrong[] = $key.' : replacedBy '.$replacement.' n\'est pas un article d\'un code connu';
				}
			}

		}

		$this->assertEquals([], $wrong, 'entrée du registre mal formée : '.implode(', ', $wrong));

	}

}
?>
