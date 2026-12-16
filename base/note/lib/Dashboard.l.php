<?php
namespace note;

/**
 * Ce que les notes apportent à l'accueil d'une structure : les dernières notes modifiées (L112, piste B
 * décidée le 2026-10-27), et rien au poste du haut.
 *
 * Le bloc est offert à qui lit les notes (`Structure::canNote()`), et ne s'allume de lui-même
 * que pour un rôle à qui aucun autre bloc ne parle : sans lui, son accueil s'arrêtait sous la date. Un
 * administrateur l'allume par la roue, et son accueil ne change pas sans qu'il le veuille.
 */
class DashboardLib {

	/** Les notes que montre le bloc : au-delà, le pied mène à la liste. */
	const int MAX = 3;

	public static function getBlocks(): array {

		return [
			// La section colore la tuile, et c'est celle où vit l'Observateur à qui le bloc s'adresse. Lourd,
			// les notes vivant dans la base de la structure, que `/` ne connecte pas. `canNote` et non
			// `canRead` : l'école et les groupes qui observent la production voient l'accueil, mais les notes
			// ne se lisent que par les membres qui en ont le droit.
			'note-latest' => [
				'section' => 'production',
				'right' => 'canNote',
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'default' => fn(\structure\Structure $eStructure): bool => (
					$eStructure->canPlanningLimited() === FALSE and
					$eStructure->canSelling() === FALSE and
					$eStructure->canAccounting() === FALSE
				),
				'max' => self::MAX,
				'position' => 30
			]
		];

	}

	public static function getContributions(): array {
		return [];
	}

	/** Le bloc ne se centre sur rien : `$focus` reste sans lecteur ici. */
	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'note-latest' => self::getLatest($eStructure)
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {
		return NoteUi::urlStructure($eStructure);
	}

	/**
	 * Une ligne par note, ou `NULL` quand le membre n'en lit aucune : le bloc disparaît plutôt que de
	 * montrer une tuile vide.
	 */
	private static function getLatest(\structure\Structure $eStructure): ?array {

		$cNote = NoteLib::getLastByStructure($eStructure, self::MAX);

		if($cNote->empty()) {
			return NULL;
		}

		return $cNote->makeArray(fn(Note $eNote) => [
			'id' => $eNote['id'],
			'title' => $eNote['title'],
			'pinned' => $eNote['pinned'],
			'updatedAt' => $eNote['updatedAt']
		]);

	}

}
?>
