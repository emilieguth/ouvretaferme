<?php
namespace structure;

class BetaAmapUi {

	public function create(BetaAmap $eBetaAmap): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/betaAmap:doCreate');

			$h .= $form->asteriskInfo();

			$h .= $form->dynamicGroups($eBetaAmap, ['amapName*', 'tool*', 'size*', 'reactive*', 'discord*', 'discordName*', 'expectations']);

			$h .= $form->group(
				content: $form->submit(s("Envoyer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-beta-amap-create',
			title: s("Essayer l'outil AMAP avant sa sortie"),
			body: $h
		);

	}

	/**
	 * À la place du formulaire, quand aucune ferme du compte n'est abonnée : les offres de la première ferme qu'il gère.
	 * `$featureOffer` est l'offre que la page a lue (`StructureLib::getFeatureOffer()`).
	 */
	public function locked(Structure $eStructure, array $featureOffer): \Panel {

		$h = implode('', StructureUi::getObserverEntries(
			'getFeatureLockEntries',
			$eStructure,
			Structure::FEATURE_AMAP_APPLICATION,
			$featureOffer,
			function(?string $offer, bool $trial = FALSE) {

				if($trial) {
					return s("La candidature aux essais de l'outil AMAP s'ouvre avec la souscription à l'offre {offer}.", ['offer' => $offer]);
				}

				return s("Proposer votre AMAP aux essais est réservé aux abonnés.");

			},
			TRUE,
			s("Découvrir les offres pour {name}", ['name' => encode($eStructure['name'])])
		));

		return new \Panel(
			id: 'panel-beta-amap-create',
			title: s("Essayer l'outil AMAP avant sa sortie"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = BetaAmap::model()->describer($property, [
			'amapName' => s("Nom de votre AMAP"),
			'tool' => s("Quel outil utilisez-vous aujourd'hui pour gérer votre AMAP ?"),
			'size' => s("Combien d'adhérents compte votre AMAP ?"),
			'reactive' => s("Pourrez-vous tester rapidement chaque nouveauté ?"),
			'discord' => s("Utilisez-vous Discord ?"),
			'discordName' => s("Votre pseudo Discord"),
			'expectations' => s("Dites-nous ce que vous attendez d'un outil pour gérer votre AMAP"),
		]);

		switch($property) {

			case 'tool' :
				$d->placeholder = s("Un tableur, AmapJ, Clic'AMAP, du papier…");
				break;

			case 'size' :
				$d->field = 'radio';
				$d->values = [
					BetaAmap::LESS_30 => s("Moins de 30"),
					BetaAmap::FROM_30 => s("De 30 à 59"),
					BetaAmap::FROM_60 => s("De 60 à 99"),
					BetaAmap::FROM_100 => s("100 ou plus"),
				];
				$d->attributes = ['columns' => 2, 'required' => TRUE];
				break;

			case 'reactive' :
				$d->field = 'yesNo';
				break;

			case 'discord' :
				$d->field = 'yesNo';
				$d->labelAfter = \util\FormUi::info(s("Discord est indispensable pour échanger avec l'équipe pendant les essais."));
				break;

		}

		return $d;

	}

}
?>
