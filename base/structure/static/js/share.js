class StructureShareOnboarding extends MainOnboarding {

	// MainOnboarding fait avancer l'assistant sur Entrée dans un champ, sans soumettre le
	// formulaire : la saisie de l'étape serait perdue. Les deux avances voulues — passer l'étape,
	// et l'enregistrement réussi — appellent goTo() directement.
	static next() {
	}

}

document.delegateEventListener('click', '.community-share [data-action="community-share-skip"]', function() {
	StructureShareOnboarding.goTo(2);
});

