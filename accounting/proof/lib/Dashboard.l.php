<?php
namespace proof;

/**
 * Ce que les justificatifs apportent à l'accueil d'une structure : un raccourci vers leur page (décidé le 2026-12-12), et
 * aucun bloc.
 */
class DashboardLib {

	public static function getBlocks(): array {
		return [];
	}

	/**
	 * Le raccourci de la page des justificatifs, sous les droits du « + » qui y mène aussi
	 * (`StructureTemplate::getAccountingGestures()`) : qui lit la comptabilité et peut déposer. Il s'offre à la
	 * structure qui tient le module de gestion, avec l'offre ou sans elle, et à celle qui n'a ni l'un ni l'autre, où la
	 * page montre la présentation des justificatifs. Rangé entre les ventes et la banque.
	 *
	 * Sur la carte de la structure de l'accueil du compte, il prend sa case dans la grille de démarrage tant qu'elle
	 * paraît, et ne se montre en pastille que parmi d'autres (décidé le 2026-12-13).
	 */
	public static function getContributions(): array {

		return [
			'proof-shortcut' => [
				'slot' => 'shortcut',
				'icon' => 'paperclip',
				'section' => 'accounting',
				'right' => ['canObserveAccounting', 'canDepositProof'],
				'accept' => [
					'acceptAccounting',
					'acceptProof',
					fn(\structure\Structure $eStructure): bool => (
						$eStructure->hasAccounting() or
						PreviewLib::assertPresentation($eStructure)
					),
				],
				'position' => 60,
				'home' => \dashboard\DashboardSetting::HOME_START
			]
		];

	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {
		return NULL;
	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'proof-shortcut' => \structure\StructureUi::urlProofs($eStructure)
		};

	}

}
?>
