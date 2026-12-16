<?php
namespace main;

/**
 * Les lignes d'un formulaire qu'on ajoute, retire et range à la poignée (formRows.js), comme les
 * choix d'une question ou les objectifs d'une formation. L'ordre part avec le formulaire.
 *
 * La table porte getAttributes(), chaque ligne `data-form-row` et `\main\DesignUi::getDragHandle()`,
 * et sa croix `MainFormRows.remove(this)`, que l'écran écrit, puisque sa teinte dit si la ligne se
 * retire encore. getAdd() se pose juste après la table, sous le même parent. Le gabarit d'une ligne
 * neuve est un `<template>` hors du formulaire, où `{index}` devient le rang de la ligne : chaque
 * champ en tire son nom et son id.
 */
class FormRowsUi {

	public static function getAttributes(): string {

		SortUi::load();
		\Asset::js('main', 'formRows.js');

		return 'data-form-rows '.attr('onrender', 'MainFormRows.init(this)');

	}

	/**
	 * @param string $template Le sélecteur du gabarit, `#learning-objective-template` par exemple
	 * @param int $rows Le nombre de lignes rendues, donc le prochain rang libre
	 * @param int $max Le nombre de lignes permis, au-delà duquel le bouton disparait
	 * @param string $label Le libellé du bouton, « Ajouter un choix » par exemple
	 * @param string $focus Le champ qui reçoit le focus dans la ligne neuve, son premier champ sinon
	 */
	public static function getAdd(string $template, int $rows, int $max, string $label, string $focus = ''): string {
		return '<a onclick="MainFormRows.add(this)" data-form-template="'.$template.'" data-index="'.$rows.'" data-max="'.$max.'"'.($focus === '' ? '' : ' '.attr('data-form-focus', $focus)).' class="btn btn-outline-primary btn-sm'.($rows >= $max ? ' hide' : '').'">'.\Asset::icon('plus-circle').' '.$label.'</a>';
	}

}
?>
