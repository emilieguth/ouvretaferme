<?php
namespace dashboard;

/**
 * Ce qu'un membre a réglé de son accueil dans une structure : une ligne par pièce réglée, et rien
 * pour celles qu'il n'a jamais touchées.
 *
 * `name` porte indifféremment un bloc ou une contribution, les deux formes de déclaration que le
 * moteur connaît : c'est le mot que le moteur emploie lui-même (`DashboardLib::getEntry()`), et la
 * table en range les deux, et la file sous le nom de son emplacement (L161b). Il porte aussi le nom d'un univers, pour son seul rang (L39) : l'état d'un
 * univers se déduit toujours de ses blocs, l'éteindre les éteint tous, et la ligne à son nom ne dit
 * que sa place. Son `hidden` n'est jamais lu, et `PreferenceLib::updateHidden()` refuse de l'écrire.
 *
 * Une préférence n'est lisible que par son propre utilisateur, et écrivable par lui dans une
 * structure qu'il peut ouvrir : deux droits, donc `canRead()` et `canWrite()` séparés, et
 * `canCreate`/`canUpdate`/`canDelete` qui retombent sur le second (`framework/core/Data.php`).
 */
class Preference extends PreferenceElement {

	public function canRead(): bool {

		$this->expects(['user']);

		$eUserOnline = \user\ConnectionLib::getOnline();

		if($eUserOnline->empty()) {
			return FALSE;
		}

		return ($this['user']->is($eUserOnline));

	}

	/**
	 * Écrire son réglage demande plus que le lire : la ligne est la sienne, **et** la structure est
	 * une structure qu'il peut ouvrir. Sans le second, le membre d'une structure pourrait régler son
	 * accueil dans n'importe quelle autre, l'identifiant de structure venant du formulaire.
	 *
	 * `canRead()` ne pose pas cette question : une ligne déjà écrite est la sienne par construction,
	 * `PreferenceLib` ne lisant jamais que `whereUser(getOnline())`.
	 */
	public function canWrite(): bool {

		$this->expects(['user', 'structure']);

		if($this->canRead() === FALSE) {
			return FALSE;
		}

		return $this['structure']->canRead();

	}

	/**
	 * Ce que l'élément tolère, et non qui le demande : une structure dont l'accueil n'est pas ouvert, ou
	 * qui le voit sous le voile de l'offre (L170), n'a aucun réglage à recevoir, un geste que l'écran
	 * refuse ne s'écrivant pas non plus par sa route. La règle est rangée ici et non dans `canWrite()` parce que
	 * `ModuleApi` n'appelle que les `accept*` (`framework/core/Api.php`), et qu'une règle d'état posée
	 * dans un `can*` serait invisible depuis l'API.
	 */
	public function acceptWrite(): bool {

		$this->expects(['structure']);

		return (
			DashboardSetting::isEnabled($this['structure']) and
			DashboardLib::getLockOffer($this['structure'], \structure\Structure::FEATURE_DASHBOARD) === []
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('name')
			// replaceCheck : la règle couvre ce que le schéma vérifie et davantage. Le schéma borne la
			// longueur d'un texte libre ; ici la liste est fermée, et c'est l'inventaire des packages
			// qui la donne, complété des raccourcis démultipliés que cette structure offre, une boutique
			// d'une autre structure ne désignant rien ici (L113).
			->replaceCheck(function(string $name): bool {

				$this->expects(['structure']);

				return (
					in_array($name, self::getNames(), TRUE) or
					array_key_exists($name, DashboardLib::loadShortcuts($this['structure'], [], setting: TRUE))
				);

			});

		$l->property('column')
			// Un bloc et la file se déplacent d'une colonne à l'autre (L161b) : une contribution est posée
			// par le socle à son emplacement, et un bloc à découvert suit les colonnes sur toute la largeur.
			->addAfterCheck('block', function(?string $column): bool {

				// Un nom refusé porte déjà son refus, que celui de la colonne doublerait.
				if($column === NULL or $this->offsetExists('name') === FALSE) {
					return TRUE;
				}

				if($this['name'] === DashboardSetting::QUEUE) {
					return TRUE;
				}

				$blocks = DashboardLib::getBlocks();

				return (
					array_key_exists($this['name'], $blocks) and
					$blocks[$this['name']]['shape'] !== DashboardSetting::OPEN
				);

			});

		$l->property('view')
			// replaceCheck : la liste est fermée, ce sont les vues que le bloc déclare, et le schéma n'en
			// borne que la longueur. Le socle ne sait pas ce qu'une vue montre, il sait qu'elle est offerte.
			->replaceCheck(function(?string $view): bool {

				if($view === NULL) {
					return TRUE;
				}

				// Un nom refusé porte déjà son refus, que celui de la vue doublerait.
				if($this->offsetExists('name') === FALSE) {
					return TRUE;
				}

				$blocks = DashboardLib::getBlocks();

				return (
					array_key_exists($this['name'], $blocks) and
					in_array($view, $blocks[$this['name']]['views'], TRUE)
				);

			});

	}

	/**
	 * Les noms qu'une ligne peut porter. Un nom qu'aucun package ne déclare n'a aucune pièce à
	 * éteindre, ni un bloc que le socle fait paraître, et une contribution d'un emplacement que le membre ne règle pas n'a pas d'interrupteur.
	 *
	 * Les univers n'y sont plus : ils ne se rangent plus (retours du 01/11/2026), et les lignes qu'un
	 * membre a écrites à leur nom ne sont plus lues.
	 */
	public static function getNames(): array {

		// Un bloc que le socle fait paraître (`until`) n'a pas d'interrupteur. La file en a un, à son
		// nom d'emplacement (`DashboardLib::getQueue()`).
		$names = array_keys(array_filter(DashboardLib::getBlocks(), fn(array $declaration) => $declaration['until'] === NULL));
		$names[] = DashboardSetting::QUEUE;

		// Une contribution démultipliée ne règle que ses pièces, dont les noms dépendent de la structure.
		foreach(DashboardLib::getContributions() as $name => $contribution) {
			if(
				in_array($contribution['slot'], DashboardSetting::SLOTS_FIXED, TRUE) === FALSE and
				$contribution['each'] === NULL
			) {
				$names[] = $name;
			}
		}

		return $names;

	}

}
?>
