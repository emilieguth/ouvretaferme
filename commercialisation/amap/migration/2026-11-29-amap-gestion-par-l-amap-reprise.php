<?php
return new class extends \data\UpgradeLib {

	/**
	 * Les structures qui laissaient leurs référents composer leurs contrats (`referentCompose = 1`) autorisent
	 * désormais l'AMAP à les gérer en leur nom (`Producer.manage`), et l'apprennent par un courriel, le bureau
	 * recevant le même droit qu'elles n'ont pas demandé (`ProducerLib::notifyManageTakenOver()`). Le script part
	 * avec le code qui écrit ce courriel.
	 *
	 * Une ligne n'est reprise que si elle a une AMAP, que le rattachement est actif et que la structure qui livre
	 * l'est aussi : un rattachement propre n'a pas de bureau, un rattachement retiré n'a plus d'autorisation, et
	 * un accord posé sans courriel sur une structure fermée serait un accord que personne ne lit. Chacune de ces
	 * lignes perd l'ancien accord, que la structure redonne depuis l'onglet Paramétrage si elle le veut.
	 *
	 * Chaque ligne passe à `referentCompose = 0`, reprise ou non : c'est la marque de la reprise faite. Sans elle,
	 * le contrôle resterait faux après le retrait d'un accord repris, et le déploiement suivant le rétablirait.
	 * La ligne, l'accord et le courriel, mis en attente dans `mailEmail` par `SendLib`, s'écrivent dans la même
	 * transaction de la base commune.
	 *
	 * Ce que le script détruit : la valeur 1 de `referentCompose`, une fois reportée dans `manage`.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'referentCompose') === FALSE) {
				continue;
			}

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'manage') === FALSE) {
				return FALSE;
			}

			if((int)\amap\Producer::model()->pdo()->selectUnique('SELECT COUNT(*) FROM '.$base.'.amapProducer WHERE referentCompose = 1') > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapProducer', 'referentCompose') === FALSE) {
				continue;
			}

			$ids = array_map(intval(...), array_column(\amap\Producer::model()->pdo()->select('SELECT id FROM '.$base.'.amapProducer WHERE referentCompose = 1 ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC), 'id'));

			$taken = 0;
			$erased = 0;

			foreach($ids as $id) {

				\amap\Producer::model()->beginTransaction();

					$eProducer = \amap\Producer::model()
						->select(['id', 'amap', 'producer' => ['status'], 'status', 'manage'])
						->whereId($id)
						->option('for-update')
						->get();

					// Le modèle ne déclare plus `referentCompose` : la colonne se relit et s'écrit en SQL, sous le verrou
					// que la lecture de l'élément vient de poser. Les lectures simples de la transaction partent toutes après
					// ce verrou : elles voient la dernière version validée, celle qu'un second déploiement aurait remise à 0.
					$referentCompose = (int)\amap\Producer::model()->pdo()->selectUnique('SELECT referentCompose FROM '.$base.'.amapProducer WHERE id = '.$id);

					if($referentCompose === 0) {
						\amap\Producer::model()->commit();
						continue;
					}

					$takes = (
						$eProducer['amap']->notEmpty() and
						$eProducer['status'] === \amap\Producer::ACTIVE and
						$eProducer['producer']->active()
					);

					if($takes) {
						$eProducer['manage'] = \amap\Producer::GRANTED;
						\amap\ProducerLib::update($eProducer, ['manage']);
					}

					\amap\Producer::model()->pdo()->exec('UPDATE '.$base.'.amapProducer SET referentCompose = 0 WHERE id = '.$id);

					if($takes) {
						\amap\ProducerLib::notifyManageTakenOver($eProducer);
					}

				\amap\Producer::model()->commit();

				if($takes) {
					$taken++;
					echo 'amapProducer '.$id.' repris, courriel en attente'."\n";
				} else {
					$erased++;
					echo 'amapProducer '.$id.' non repris, accord effacé sans courriel'."\n";
				}

			}

			echo 'reprise jouee, '.$taken.' accord(s) repris, '.$erased.' effacé(s)'."\n";

		}

	}

};
?>
