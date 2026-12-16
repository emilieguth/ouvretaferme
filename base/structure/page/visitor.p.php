<?php
/**
 * Les réseaux et groupes de formation actifs dont le compte n'est pas membre, qu'il ouvre par
 * `MemberLib::getVisitor()`, une rangée par nature. Une ouverture depuis la page passe par la même visite que toute
 * autre, donc au journal de l'administration. Un autre compte n'a rien à y lire : la page lui répond comme une page
 * inconnue.
 * Planche « groupe-g193-tous-les-reseaux » (1B, 2a, 3a, arbitrée le 07/12/2026).
 */
new Page()
	->get('/autres-groupes', function($data) {

		\user\ConnectionLib::checkLogged();

		if(\structure\MemberLib::isVisitorOnline() === FALSE) {
			throw new NotExistsAction();
		}

		$data->ccStructure = \structure\StructureLib::getVisitableByUser($data->eUserOnline);

		throw new ViewAction($data);

	});
?>
