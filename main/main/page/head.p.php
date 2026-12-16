<?php
/**
 * Le commit en production, pour que chaque poste sache qu'un déploiement a eu lieu, et le statut du dernier
 * déroulé, qui dit si ce commit peut encore être défait. La route est signée : le commit déployé dit quels
 * correctifs poussés ne le sont pas encore.
 */
new Page()
	->remote('index', 'head', function($data) {

		throw new DataAction(\main\HeadLib::getText(), 'text/plain');

	});
?>
