<?php
namespace amap;

class MainObserverUi {

	public static function getAdminLinks(): array {

		return [
			'amap' => ['/amap/admin/', \Asset::icon('basket-fill').'<div class="base-nav-link-legend">'.s("AMAP").'</div>'],
		];

	}

	public static function getDataLists(): array {

		return [
			'amap-adherents' => ['label' => s("Colonnes de l'import des adhérents d'AMAP"), 'list' => CsvUi::getImportCustomersDataList(...)],
			'amap-export-adherents' => ['label' => s("Colonnes de l'export des adhérents d'AMAP"), 'list' => CsvUi::getExportCustomersDataList(...)],
			'amap-export-adhesions' => ['label' => s("Colonnes de l'adhésion dans l'export des adhérents d'AMAP"), 'list' => CsvUi::getExportCustomersDataList(...)],
			'amap-export-formulaire' => ['label' => s("Colonnes du formulaire d'adhésion dans l'export des adhérents d'AMAP"), 'list' => CsvUi::getExportCustomersDataList(...)],
		];

	}

}
?>
