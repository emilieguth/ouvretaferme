<?php
/**
 * Les relevés de prix ouverts à tous, sans compte.
 *
 * Ce qu'on y montre est délibérément moins que ce que voient les contributeurs :
 * le prix moyen national de chaque cotation publiée, et rien d'autre. La zone,
 * la fourchette des déciles, l'évolution, la position de sa propre structure et
 * le document mensuel restent la contrepartie de la réciprocité — sans quoi
 * renseigner ses prix ne rapporterait plus rien.
 */
new Page()
	->get('/mercuriale', fn() => throw new RedirectAction('/releves-de-prix'))
	->get('/releves-de-prix', function($data) {

		[
			'date' => $data->date,
			'filters' => $data->filters,
			'cSector' => $data->cSector,
			'cQuotation' => $data->cQuotation,
			'respondents' => $data->respondents,
		] = \quotation\ResultLib::getPublic();

		$data->eStructureContribute = \quotation\ContributeLib::getOpenStructure($data->ccStructureUser);

		throw new ViewAction($data);

	});
?>
