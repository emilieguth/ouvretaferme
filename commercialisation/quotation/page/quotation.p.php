<?php
new \quotation\QuotationPage()
	->applyElement(function($data, \quotation\Quotation $e) {

		// La structure entière et non son seul id : `acceptUpdate()` lit le type du groupe, et le
		// panneau lit la cotation dans le catalogue de ce groupe.
		if($e['community']->notEmpty()) {
			$e['community'] = \structure\StructureLib::getById($e['community']);
		}

	})
	// Le panneau lit la cotation dans le catalogue du groupe, qui charge le nom et la vignette de
	// l'espèce posée, et le nom de l'unité de son sous-titre.
	->update(function($data) {

		$data->eQuotation = \quotation\CommunityLib::getCatalog($data->e['community'], $data->e)->first() ?? throw new NotExpectedAction('Quotation not in catalog');

		throw new \ViewAction($data);

	})
	// L'espèce peut faire passer la cotation sous un autre titre du tableau : la page se recharge.
	->doUpdate(fn($data) => throw new ReloadAction('quotation', 'Quotation::updated'));
?>
