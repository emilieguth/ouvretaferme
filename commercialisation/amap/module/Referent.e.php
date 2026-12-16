<?php
namespace amap;

class Referent extends ReferentElement {

	/**
	 * Le producteur porte tout ce que les droits interrogent : l'AMAP qui désigne, la structure qui
	 * livre, et l'état qui dit si la désignation accepte encore d'être écrite.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'producer' => ['amap', 'producer', 'status']
		];

	}

	/**
	 * Une désignation se lit partout où se lit le producteur qu'elle porte : le bureau, la ferme, et
	 * le référent sur ses propres producteurs. Une seule règle, celle de `Producer`.
	 *
	 * L'adhérent n'y entre pas, et lit pourtant le nom des référents sur la carte de chaque producteur de
	 * son accueil : cette lecture ne tient qu'à la garde de la page (`acceptAmapHome`, `page/home.p.php`)
	 * et à la sélection de `ReferentLib::fillProducers()`, sans adresse.
	 */
	public function canRead(): bool {

		$this->expects(['producer']);
		return $this['producer']->canRead();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()`, qui s'ouvre au référent et à la
	 * ferme. Désigner et retirer appartiennent au seul bureau de l'AMAP.
	 */
	public function canWrite(): bool {

		$this->expects(['producer']);
		return $this['producer']['amap']->canManage();

	}

	/**
	 * Un producteur retiré de l'AMAP ne se voit plus désigner de référent. Ses lignes ne sont pas
	 * supprimées pour autant : la désignation revient telle quelle à la réactivation.
	 */
	public function acceptWrite(): bool {

		$this->expects(['producer']);
		return ($this['producer']['status'] === Producer::ACTIVE);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('user')
			->addAfterCheck('duplicate', function(\user\User $eUser): bool {

				$this->expects(['designated']);

				return in_array($eUser['id'], $this['designated'], TRUE) === FALSE;

			})
			->addAfterCheck('designable', function(\user\User $eUser): bool {

				$this->expects(['cUserDesignable']);

				return $this['cUserDesignable']->offsetExists($eUser['id']);

			});

	}

}
?>
