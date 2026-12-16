<?php
namespace dashboard;

/**
 * Le nom qu'un membre donne à une colonne de son accueil dans une structure (retours du 01/11/2026) :
 * une ligne par colonne renommée, et rien pour celles qui gardent leur nom, que l'écran donne alors
 * (`DashboardUi::getColumnName()`).
 *
 * Mêmes droits que `Preference`, et pour la même raison : la ligne n'est lisible que par son
 * utilisateur, et écrivable par lui dans une structure qu'il peut ouvrir.
 */
class PreferenceColumn extends PreferenceColumnElement {

	public function canRead(): bool {

		$this->expects(['user']);

		$eUserOnline = \user\ConnectionLib::getOnline();

		if($eUserOnline->empty()) {
			return FALSE;
		}

		return ($this['user']->is($eUserOnline));

	}

	public function canWrite(): bool {

		$this->expects(['user', 'structure']);

		if($this->canRead() === FALSE) {
			return FALSE;
		}

		return $this['structure']->canRead();

	}

}
?>
