<?php
/**
 * Le corps d'un groupe et d'un réseau, les deux types `COMMUNITY` (`CommunityCommonTemplate`), partagé
 * par leurs gabarits (`CommunityTemplate`, `NetworkTemplate`), qui n'ont pas de parent commun pour le
 * porter : le premier hérite de celui d'une ferme, le second de `GroupTemplate`, qu'il partage avec
 * une AMAP. Le groupe pose la barre de portée en tête de son corps, le réseau dans son bandeau.
 */
trait CommunityContentTemplate {

	// La barre de portée, qu'aucun écran ne montre pendant la mise en route. Une ligne posée dans
	// `scopeLine` sort du même `getScopeLine()`, pour que la barre ait une seule forme quel que soit
	// l'écran qui la filtre.
	protected function getCommunityScope(): string {

		if($this->data->start !== NULL) {
			return '';
		}

		$class = \structure\StructureUi::getClass($this->data->eStructure);

		return $this->data->scopeLine ?? new $class()->getSectionLine(
			$this->data->eStructure,
			$this->data->cSection,
			$this->data->cSectionClosed,
			$this->data->eSection,
			$this->data->sectionChoice,
			$this->data->sectionApply
		);

	}

	protected function getCommunityContent(string $stream): string {

		$class = \structure\StructureUi::getClass($this->data->eStructure);

		$h = '';

		// L'appel à l'action vit dans le gabarit et non dans chaque vue : c'est le même geste qu'on
		// propose sur tous les écrans du groupe ou du réseau tant qu'il n'est pas peuplé, et le recopier
		// vue par vue l'aurait laissé diverger. Les routes qui le montrent le demandent par
		// `onboardingApply`, dont le défaut est FAUX.
		//
		// ⚠️ Un groupe ou un réseau en cours de mise en route porte son parcours à la place, sur l'accueil,
		// et rien sur les autres écrans (`prepareStart()`) : deux guides pour le même geste ne se
		// mettraient pas à jour ensemble. `start` ne se pose que sur la route qui déclare `startApply`, et
		// vaut `NULL` partout ailleurs.
		if($this->data->startWelcome) {

			$h .= \structure\CommunityStartUi::getWelcome(
				$this->data->eStructure,
				$this->data->cSection,
				$this->data->startCounts,
				$this->tab
			);

		} else if($this->data->start !== NULL) {

			$h .= \structure\CommunityStartUi::getStartSteps(
				$this->data->eStructure,
				$this->data->cSection,
				$this->data->startCounts,
				$this->data->eInviteLink,
				$this->data->start,
				$this->data->startOrigin
			);

		} else if($this->data->onboardingApply) {
			$h .= new $class()->getOnboarding($this->data->eStructure, $this->data->onboarding);
		}

		// Le parcours remplace l'accueil tant que la mise en route n'est pas terminée.
		if($this->data->start === NULL) {
			$h .= $stream;
		}

		return $h;

	}

}
?>
