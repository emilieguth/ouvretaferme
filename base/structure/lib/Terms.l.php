<?php
namespace structure;

/**
 * L'acceptation des conditions générales de vente de Ouvretaferme, une ligne par personne, par structure et par version,
 * comme celle des CGU (décidé le 2026-11-15).
 *
 * Les CGV sont celles de `main/document/cgv.pdf`. Elles s'acceptent à l'abonnement, où l'administrateur coche la case,
 * et par l'envoi d'un fichier qu'une IA peut lire (`\user\TosLib::acceptOnFeature()`), quel que soit le rôle de qui
 * envoie. Chacun accepte pour lui-même : la ligne d'un membre n'ôte rien à celle que l'administrateur écrit ensuite.
 * Elles engagent la structure, y compris après le départ de qui les a acceptées.
 *
 * Les versions et leur date d'entrée en vigueur sont dans `StructureSetting::$terms`, comme celles des CGU dans
 * `UserSetting::$tos`. La version acceptée est celle que sert `cgv.pdf`, la dernière déclarée. Ce qu'impose une
 * version nouvelle à une structure qui a accepté la précédente n'est pas décidé : `hasAccepted()` lit toutes les
 * versions et toutes les personnes (09/10/2026, « on avisera »).
 *
 * Les lignes sont une preuve : elles ne se modifient ni ne se suppriment.
 */
class TermsLib extends TermsCrud {

	public static function getLatestVersion(): int {

		return array_key_last(StructureSetting::$terms);

	}

	// Quelqu'un de la structure a accepté une version, quelle qu'elle soit
	public static function hasAccepted(Structure $eStructure): bool {

		return Terms::model()
			->whereStructure($eStructure)
			->exists();

	}

	public static function hasAcceptedLatest(Structure $eStructure, \user\User $eUser): bool {

		return Terms::model()
			->whereStructure($eStructure)
			->whereUser($eUser)
			->whereVersion(self::getLatestVersion())
			->exists();

	}

	// La dernière acceptation de la structure, par qui que ce soit
	public static function getLast(Structure $eStructure): Terms {

		return Terms::model()
			->select(Terms::getSelection() + [
				'user' => ['firstName', 'lastName'],
			])
			->whereStructure($eStructure)
			->sort(['version' => SORT_DESC, 'id' => SORT_DESC])
			->get();

	}

	/**
	 * Lit la case postée sous `terms`, refusée en `Terms::terms.check` si elle n'est pas cochée, puis enregistre
	 * l'acceptation de la dernière version par la personne connectée. L'élément inséré ne porte que ses colonnes : la
	 * case n'en est pas une.
	 */
	public static function acceptFromInput(Structure $eStructure, array $input): void {

		$fw = new \FailWatch();

		new Terms()->build(['terms'], $input);

		$fw->validate();

		self::accept($eStructure, \user\ConnectionLib::getOnline());

	}

	public static function accept(Structure $eStructure, \user\User $eUser): void {

		$eStructure->expects(['id']);
		$eUser->expects(['id']);

		$eTerms = new Terms([
			'structure' => $eStructure,
			'user' => $eUser,
			'version' => self::getLatestVersion(),
		]);

		// Deux onglets ou un double clic acceptent la même version : le second n'a rien à ajouter
		try {
			self::create($eTerms);
		} catch(\DuplicateException) {
		}

	}

}
?>
