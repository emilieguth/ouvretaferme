<?php
namespace main;

/**
 * Comment l'éditeur nomme `{{colonnes:<clé>}}`, et comment le rendu d'une leçon la remplace
 * (`learning\PlaceholderUi`).
 */
class LearningObserverUi {

	/**
	 * Le libellé de chaque liste est celui que déclare le package qui la tient. La balise n'a pas de
	 * forme neutre : un tableau ne se dit pas en quelques mots.
	 */
	public static function getPlaceholderLabels(): array {

		return [
			'colonnes' => fn(?string $argument): array => [
				'label' => CsvUi::getDataLists()[$argument]['label'],
				'icon' => 'table',
				'neutral' => NULL,
			],
		];

	}

	/**
	 * Un tableau ne tient pas dans un `<p>` : il remplace le paragraphe où la balise est seule.
	 */
	public static function getPlaceholderRenderers(): array {

		return [
			'colonnes' => [
				'paragraph' => TRUE,
				'nested' => [],
				'render' => CsvUi::renderPlaceholder(...),
			],
		];

	}

}
?>
