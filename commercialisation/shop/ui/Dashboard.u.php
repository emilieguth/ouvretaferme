<?php
namespace shop;

class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'shop-dates' => s("Boutiques en ligne")
		};

	}

	/**
	 * Les mots du bouton que le socle pose en pied de carte, là où l'adresse vient de
	 * `DashboardLib::getUrl()` : un `.l.php` n'a pas le droit d'appeler `s()`, et c'est ce qui range le
	 * libellé ici et l'adresse là-bas.
	 */
	public function getUrlLabel(string $name): string {
		return s("Voir les boutiques");
	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'shop-dates' => $this->getDates($eStructure, $values),
			'shop-shortcut' => encode($values['name'])
		};

	}

	/**
	 * Un rang par boutique, en tableau sans intitulés (L127, piste S5c arbitrée le 2026-10-31, intitulés
	 * retirés en L147) : son nom en gras sur sa ligne, puis la fermeture de ses commandes, leur
	 * nombre, en badge derrière l'icône du panier pour ne pas se lire comme un montant, et leur montant hors
	 * taxes en gras, alignés en colonnes d'une boutique à l'autre
	 * (`util-rows-columns`). Les boutiques restent dans l'ordre de leurs états, ouvertes, puis bientôt
	 * ouvertes, puis fermées, sans marque d'état ni phrase : la fermeture se lit dans sa colonne. Une
	 * boutique sans commande le dit en retrait sur les deux colonnes, plutôt qu'un zéro et un tiret qui
	 * n'apprennent rien (retours du 01/11/2026). Chaque rang mène à l'écran de sa livraison (L87).
	 *
	 * La fermeture tient en un jour abrégé et une heure, la colonne ne faisant que 286 px à 1199 px. Elle
	 * n'a pas besoin de la date : la livraison suivie est la première à venir de la boutique.
	 */
	private function getDates(\structure\Structure $eStructure, array $upcoming): string {

		$rows = '';

		foreach(array_merge(...array_values($upcoming['groups'])) as $shop) {

			$eDate = new Date(['id' => $shop['id'], 'shop' => new Shop(['id' => $shop['shop']])]);

			$cells = '<div class="util-row-title"><b>'.encode($shop['shopName']).'</b></div>';
			$cells .= '<div>'.$this->getClosing($shop['closing']).'</div>';

			if($shop['sales'] > 0) {
				$cells .= '<div><span class="badge badge-neutral">'.\Asset::icon('basket').' '.$shop['sales'].'</span></div>';
				$cells .= '<div><b>'.\util\TextUi::money($shop['amount'], precision: 0).' '.s("HT").'</b></div>';
			} else {
				$cells .= '<div class="util-row-span color-muted">'.s("Aucune commande").'</div>';
			}

			$rows .= \main\DesignUi::getRow('a', $cells, attributes: ['href' => ShopUi::adminDateUrl($eStructure, $eDate)]);

		}

		return \main\DesignUi::getRows($rows, 'columns');

	}

	/**
	 * Le jour abrégé, son numéro quand le Lib le donne, et l'heure où les commandes ferment, ou rien
	 * pour une boutique qui ne les ferme pas avant la livraison.
	 */
	private function getClosing(?array $closing): string {

		if($closing === NULL) {
			return '';
		}

		$day = mb_strtolower(\util\DateUi::getDayNameShort($closing['weekday']));

		if($closing['day'] !== NULL) {
			$day .= ' '.$closing['day'];
		}

		return $day.' '.\util\DateUi::numeric($closing['time'], \util\DateUi::TIME_HOUR_MINUTE);

	}

}
?>
