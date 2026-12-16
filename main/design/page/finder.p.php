<?php
new Page()
	// L'index par besoin en texte, pour qu'un agent le lise en entier sans navigateur, à la place de la vue
	// agents de la page, qu'aucun contexte ne tient. Rendu à chaque lecture, il ne retarde jamais sur les fiches.
	//
	//   php framework/lime.php -e dev design/finder
	->cli('index', function($data) {

		$designUi = new \design\DesignUi();

		$families = $designUi->families();
		$entries = \design\FinderLib::getEntries($families, $designUi->getFinderRows(), $designUi->fiches());
		$screens = \design\FinderLib::getScreens($entries);

		echo new \design\FinderUi()->getText($families, $entries, $screens);

	})
	// La copie publiée de l'index, `DESIGN-SYSTEM-IA.txt` à la racine du dépôt, à côté de `CONTEXTE-IA.md`, pour l'agent
	// d'un contributeur. Elle retarde sur les fiches jusqu'à ce qu'on la régénère, ce que `FinderSentinel::testCopy()` exige.
	//
	//   php framework/lime.php -e dev design/finder:copy
	->cli('copy', function($data) {

		$designUi = new \design\DesignUi();

		$families = $designUi->families();
		$entries = \design\FinderLib::getEntries($families, $designUi->getFinderRows(), $designUi->fiches());

		$path = LIME_DIRECTORY.'/'.\design\FinderLib::COPY;
		file_put_contents($path, new \design\FinderUi()->getText($families, $entries, [], TRUE));

		echo $path."\n";

	});
?>
