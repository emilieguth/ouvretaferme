<?php
namespace structure;

class BetaAmap extends BetaAmapElement {

	// Une candidature n'appartient qu'à son auteur : l'équipe la lit depuis l'admin, qui a son propre contrôle
	public function canRead(): bool {

		return (
			$this['user']->notEmpty() and
			$this['user']->is(\user\ConnectionLib::getOnline())
		);

	}

	public static function properties(\PropertyList $l): void {

		// Un oui / non laissé sans réponse n'est pas un non : sans l'étape, le cast le ramènerait à FALSE
		$l->property('reactive')->required();

		// Les essais se suivent avec l'équipe sur Discord : une AMAP qui ne s'en sert pas ne pourrait pas y prendre part
		$l->property('discord')
			->required()
			->addAfterCheck('needed', fn(bool $discord): bool => $discord);

		// Le pseudo sert à inviter le candidat sur le serveur des essais
		$l->property('discordName')->required(fn(\PropertyList $l): bool => (
			$l->isBuilt('discord') and
			$this['discord'] === TRUE
		));

	}

	// Réservée au membre d'une ferme abonnée (`BetaAmapLib::getNew()`), et une candidature par utilisateur, que
	// l'index unique garde aussi contre deux envois simultanés
	public function acceptCreate(): bool {

		return (
			$this['cStructureSubscribed']->notEmpty() and
			BetaAmapLib::getByUser($this['user'])->empty()
		);

	}

}
?>
