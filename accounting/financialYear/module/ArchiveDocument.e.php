<?php
namespace financialYear;

class ArchiveDocument extends ArchiveDocumentElement {

	// Les documents de synthèse s'ouvrent aussi au rôle d'analyse, que l'écran des archives exige
	public function canRead(): bool {
		return \structure\Structure::getConnected()->canAnalyzeAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

}
?>
