<?php
namespace asset;

Class HeaderUi {

	/**
	 * @param int $nAsset Ce que l'écran compte de fiches : en dessous de trois, le raccourci d'import
	 *                    reste offert, au-delà il encombre une barre qu'on ne parcourt plus pour ça.
	 * @param bool $create Le droit de créer une fiche, et FALSE quand l'écran vide porte déjà le geste.
	 * @param bool $import Le droit d'importer un registre, calculé par la page avec le précédent.
	 */
	public function getTitle(\structure\Structure $eStructure, string $selectedView, \financialYear\Document $eDocument, bool $create, bool $import, int $nAsset = 0, string $search = ''): string {

		\Asset::js('financialYear', 'financialYearDocument.js');

		$eStructure->expects(['eFinancialYear']);
		$eStructure['eFinancialYear']->expects(['hasProjection']);

		$categories = $this->getCategories($eStructure['eFinancialYear']);

		$pages = [];

		foreach($categories as $key => $value) {
			$pages[] = [
				'url' => $value['url'],
				'label' => $value['label'],
				'selected' => ($key === $selectedView)
			];
		}

		// Les deux écrans créent la même chose, une fiche, mais on ne la nomme pas pareil selon d'où
		// l'on part : au registre c'est une immobilisation, à l'écran des acquisitions c'est
		// l'acquisition de l'exercice.
		$labelCreate = match($selectedView) {
			'acquisitions' => s("Nouvelle acquisition"),
			default => s("Nouvelle immobilisation"),
		};

		$tools = '';
		$buttonCreate = '';

		if($create) {

			$buttonCreate .= \main\DesignUi::getCreateButton(\structure\StructureUi::urlConnected('/asset/:create', $eStructure), $labelCreate);

			// Passé quelques fiches, il ne sert plus et prend la place dans une barre qui
			// en manque.
			if($import and $nAsset < 3) {
				$tools .= '<a href="'.\structure\StructureUi::urlConnected('/asset/csv', $eStructure).'" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('upload', s("Importer")).'</a>';
			}

		}

		if($eStructure->canManageAccounting()) {
			$tools .= new \financialYear\DocumentUi()->getPdfLink($eStructure, $eDocument, match($selectedView) {
				'assets' => \financialYear\DocumentLib::ASSET_AMORTIZATION,
				'acquisitions' => \financialYear\DocumentLib::ASSET_ACQUISITION,
				'projection' => \financialYear\DocumentLib::ASSET_PROJECTION,
			});
		}

		return \main\DesignUi::getPageHeader(
			$categories[$selectedView]['label'],
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			tools: $tools,
			create: $buttonCreate,
			pages: new \main\DesignUi()->getPages($pages),
			search: $search
		);

	}

	protected static function getCategories(\financialYear\FinancialYear $eFinancialYear): array {

		$projection = $eFinancialYear['hasProjection'] ? [
			'projection' => ['url' => \structure\StructureUi::urlAssets().'/simulation', 'label' => s("Simulation des amortissements")],
		] : [];

		return [
			'assets' => ['url' => \structure\StructureUi::urlAssets(), 'label' => s("Immobilisations")],
			'acquisitions' => ['url' => \structure\StructureUi::urlAssets().'/acquisitions', 'label' => s("Acquisitions")],
		] + $projection;

	}
}
