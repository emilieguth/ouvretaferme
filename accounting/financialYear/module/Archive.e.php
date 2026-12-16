<?php
namespace financialYear;

class Archive extends ArchiveElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'financialYear' => FinancialYearElement::getSelection(),
		];
	}

	// Les documents de synthèse s'ouvrent aussi au rôle d'analyse, que l'écran des archives exige
	public function canRead(): bool {
		return \structure\Structure::getConnected()->canAnalyzeAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}


	public static function properties(\PropertyList $l): void {

		$l->property('financialYear')
			->addAfterCheck('exists', function(FinancialYear &$eFinancialYear): bool {

				$this->expects([
					'id'
				]);

				$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);

				return $eFinancialYear->notEmpty();

			});

		$l->property('from')
			->replaceCheck(function(?string $from, \PropertyList $l): bool {

				if(empty($from) or ($l->isBuilt('financialYear') === FALSE and ($this['financialYear'] ?? NULL) === NULL)) {
					return FALSE;
				}

				return \util\DateLib::isValid($from) and $from >= $this['financialYear']['startDate'] and $from <= $this['financialYear']['endDate'];

			});

		$l->property('to')
			->replaceCheck(function(?string $to, \PropertyList $l): bool {

				if(empty($to) or ($l->isBuilt('financialYear') === FALSE and ($this['financialYear'] ?? NULL) === NULL)) {
					return FALSE;
				}

				return \util\DateLib::isValid($to) and $to >= $this['financialYear']['startDate'] and $to <= $this['financialYear']['endDate'];

			});

		// Hors du schéma : les types de documents que l'archive doit porter, NULL pour tout ce que l'exercice peut archiver
		$l->property('documents')
			->replaceCheck(fn(?array $documents): bool => $documents === NULL or array_all($documents, fn($document) => in_array($document, ArchiveSetting::DOCUMENT_TYPES, TRUE)))
			->replaceSet(function(?array $documents): void {
				$this['documents'] = $documents;
			});

	}

}
?>
