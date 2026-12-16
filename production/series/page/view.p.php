<?php
// Masquer Récoltes ou Temps de travail ne vaut que pour soi : rien ne s'écrit pour un lecteur sans adhésion. Séries ne se
// masque pas (`Member::filterSeriesHidden()`).
new Page(fn($data) => \structure\StructureLib::load($data))
	->post('doHide', function($data) {
		$data->eStructure->validate('canProduction');

		$display = \structure\Member::POST('display', 'viewSeries', \structure\Member::AREA);
		$hide = POST('hide', 'bool');

		$displays = \structure\Member::filterSeriesHidden($data->eStructure->getView('viewSeriesHidden'));
		$displays = $hide ? array_merge($displays, [$display]) : array_diff($displays, [$display]);

		\structure\MemberLib::setView('viewSeriesHidden', $data->eStructure, \structure\Member::filterSeriesHidden($displays));

		// Masquée, la vue qu'on regardait laisse la place à Séries, que rien ne retire
		throw new RedirectAction(\structure\StructureUi::urlCultivationSeries($data->eStructure, $hide ? \structure\Member::AREA : $display, POST('season', '?int')));

	});
?>
