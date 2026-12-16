<?php
namespace migration;

class History extends HistoryElement {

	// Seules les routes `data/migration` et `data/upgrade` l'écrivent, et elle ne se lit que par
	// HistoryLib, pour le serveur qui répond : aucune page ni API ne la sert.
	public function canRead(): bool {
		return FALSE;
	}

}
?>
