<?php
namespace toolbox;

/**
 * Ce que la Boîte à outils apporte à l'accueil d'une structure : un raccourci par outil (L154), et aucun
 * bloc.
 */
class DashboardLib {

	public static function getBlocks(): array {
		return [];
	}

	/**
	 * Un raccourci par outil que la Boîte propose, rangé après le plan d'assolement, sous le droit de
	 * l'onglet Boîte à outils du menu (`structure\MenuLib::getProductionMenus()`) : tout membre qui a un
	 * droit sur la production d'une structure productrice, ce qu'un groupe n'est pas.
	 *
	 * Le réglage les offre tous, que la structure s'en serve ou non. Ceux que le membre a mis en favori
	 * s'allument d'eux-mêmes : c'est déjà son choix de raccourci dans la Boîte.
	 *
	 * La carte de la structure sur l'accueil du compte ne les reprend pas (décidé le 2026-11-11) : elle
	 * mène aux écrans de la structure, et un outil s'ouvre depuis le tableau de bord ou la Boîte.
	 */
	public static function getContributions(): array {

		return [
			'toolbox-shortcut' => [
				'slot' => 'shortcut',
				'icon' => fn(array $data): string => ToolUi::getIcon($data['tool']),
				'section' => 'production',
				'feature' => 'production',
				'right' => ['canProduction', 'canWrite'],
				'accept' => ['acceptProduction'],
				'default' => fn(\structure\Structure $eStructure, array $data): bool => $data['favorite'],
				'position' => 35,
				'home' => FALSE,
				'each' => fn(\structure\Structure $eStructure): array => self::getShortcuts($eStructure)
			]
		];

	}

	/**
	 * Les outils que la Boite propose (`ToolboxSetting::isOpen()`), par leur valeur de `ToolboxSetting::TOOLS`,
	 * qui nomme aussi leur ligne de préférence, dans l'ordre de l'inventaire.
	 */
	private static function getShortcuts(\structure\Structure $eStructure): array {

		$toolsFavorite = ToolLib::getFavorites($eStructure);
		$shortcuts = [];

		foreach(ToolboxSetting::TOOLS as $tool) {

			if(ToolboxSetting::isOpen($eStructure, $tool)) {
				$shortcuts[$tool] = [
					'tool' => $tool,
					'favorite' => in_array($tool, $toolsFavorite, TRUE)
				];
			}

		}

		return $shortcuts;

	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {
		return NULL;
	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'toolbox-shortcut' => ToolUi::urlTool($eStructure, $data['tool'])
		};

	}

}
?>
