<?php
namespace cash;

class Archive extends ArchiveElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	// Aussi la création, par acceptCreate() du cadriciel
	public function acceptRead(): bool {
		return \main\MainSetting::$archiveOpen;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('to')
			->addAfterCheck('consistency', function(string $to): bool {

				$this->expects([
					'from'
				]);

				return ($to >= $this['from']);

			})
			->addAfterCheck('interval', function(string $to, \PropertyList $l): bool {

				if($l->isInvalid('to') or $l->isInvalid('from')) {
					return TRUE;
				}

				// La périodicité d'archivage est au plus annuelle ou par exercice (BOI-TVA-DECLA-30-10-30, § 220) :
				// l'archive de la clôture couvre l'exercice, dont la durée peut dépasser un an
				if($l->origin === 'closing') {
					return TRUE;
				}

				$date1 = new \DateTime($this['from']);
				$date2 = new \DateTime($to);

				$diff = $date1->diff($date2);

				return $diff->days <= 366;

			})
			->addAfterCheck('notOver', function(string $to): bool {

				// Une archive produite avant la fin de sa période laisse hors de toute archive ce qui s'y enregistre ensuite
				return ($to < \Clock::date());

			})
			->addAfterCheck('draft', function(string $to, \PropertyList $l): bool {

				if($l->isInvalid('to') or $l->isInvalid('from')) {
					return TRUE;
				}

				// L'archive ne porte que les lignes validées (CsvLib::getExport()) : un brouillon de la période n'entrerait dans aucune
				return Cash::model()
					->whereStatus(Cash::DRAFT)
					->whereDate('BETWEEN', new \Sql(Cash::model()->format($this['from']).' AND '.Cash::model()->format($to)))
					->exists() === FALSE;

			});

	}

}
?>