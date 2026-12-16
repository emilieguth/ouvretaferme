<?php
namespace structure;

class Feature extends FeatureElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public static function properties(\PropertyList $l): void {

		// Éteindre reste toujours possible : seul l'allumage dépend du type de structure. Un groupe ou une AMAP
		// porte `production` vrai par défaut sans avoir de planning, d'où les deux étapes suivantes, qui ne
		// lisent pas le drapeau seul.
		$l->property('production')
			->addAfterCheck('producer', function(bool $value): bool {

				$this->expects(['structure']);

				return ($value === FALSE or $this['structure']->acceptProduction());

			});

		// Le temps de travail se saisit dans le planning : il ne s'allume qu'avec la production, et s'éteint toujours.
		$l->property('time')
			->addAfterCheck('production', function(bool $value): bool {

				$this->expects(['structure']);

				return (
					$value === FALSE or
					($this['structure']->acceptProduction() and $this['structure']->conf(Feature::class)['production'])
				);

			});

		$l->property('hasHr')
			->addAfterCheck('production', function(bool $value): bool {

				$this->expects(['structure']);

				return (
					$value === FALSE or
					($this['structure']->acceptProduction() and $this['structure']->conf(Feature::class)['production'])
				);

			})
			// L'allumage demande l'offre, comme l'accès (`Structure::acceptHr()`). Éteindre reste toujours possible.
			->addAfterCheck('offer', function(bool $value): bool {

				$this->expects(['structure']);

				return ($value === FALSE or $this['structure']->acceptHrOffer());

			});

		// Une bêta est réservée aux producteurs abonnés (`StructureSetting::BETAS`, `Structure::acceptBeta()`), parce que ses
		// interrupteurs vivent sur l'écran Fonctionnalités, qui ne s'ouvre qu'à un producteur. Seul l'allumage le demande :
		// un abonnement échu n'éteint rien, la caisse d'un marché en cours ne se coupant pas avec lui.
		foreach(StructureSetting::BETAS as $beta) {

			$l->property($beta)
				->addAfterCheck('producer', function(bool $value): bool {

					$this->expects(['structure']);

					return ($value === FALSE or $this['structure']->acceptProduction());

				})
				->addAfterCheck('offer', function(bool $value): bool {

					$this->expects(['structure']);

					return ($value === FALSE or $this['structure']->acceptBeta());

				});

		}

		// Les abonnements s'allument avec l'offre, comme l'accès (`Structure::acceptContracts()`), et ne s'éteignent qu'une
		// fois chaque abonnement terminé : ce qui est souscrit se sert jusqu'à la dernière livraison.
		$l->property('hasContracts')
			->addAfterCheck('open', function(bool $value): bool {

				$this->expects(['structure']);

				return ($value === FALSE or \pass\PassSetting::isActive($this['structure']));

			})
			->addAfterCheck('offer', function(bool $value): bool {

				$this->expects(['structure']);

				return ($value === FALSE or $this['structure']->acceptFeature(Structure::FEATURE_CONTRACTS));

			})
			->addAfterCheck('active', function(bool $value): bool {

				$this->expects(['structure']);

				return ($value === TRUE or \pass\PassLib::hasActive($this['structure']) === FALSE);

			});

		// Le refus nomme les dates, il passe donc par une exception, seule voie qui porte des arguments
		// jusqu'au message.
		$l->property('hasCommunityLearning')
			->addAfterCheck('enrolled', function(bool $value): bool {

				if($value === TRUE) {
					return TRUE;
				}

				$this->expects(['structure']);

				$cDate = \learning\DateLib::getEnrolledByCommunity($this['structure']);

				if($cDate->notEmpty()) {
					throw new \FailException('structure\Feature::hasCommunityLearning.enrolled', ['cDate' => $cDate]);
				}

				return TRUE;

			});

	}

}
?>