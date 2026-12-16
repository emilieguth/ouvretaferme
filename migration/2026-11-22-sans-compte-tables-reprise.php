<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les membres et les fermes déjà dans un réseau reçoivent leur fiche, comme ceux qui y entrent depuis la mise en
	 * ligne des écritures : par `network\PersonLib::synchronizeMember()` et `network\ProducerLib::synchronizeAffiliation()`,
	 * les mêmes appels que `structure\MemberLib::create()` et `structure\AffiliationLib::create()`. Les adhésions passent
	 * d'abord, le lien d'une ferme cherchant la fiche de la personne qui l'a rattachée.
	 *
	 * Seule la base commune porte des fiches : la démonstration n'en copie aucune (`DemoLib::COPY_PACKAGE_EXCLUDE`).
	 * Chaque adhésion et chaque rattachement s'écrit dans sa transaction : un script interrompu reprend là où il s'est
	 * arrêté, `check()` ne comptant que ce qui manque.
	 */
	public function check(): bool {

		if($this->getMembersMissing()->notEmpty()) {
			return FALSE;
		}

		foreach($this->getNetworks() as $eStructure) {

			if($this->getAffiliationsMissing($eStructure)->notEmpty()) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		$cMember = $this->getMembersMissing();

		foreach($cMember as $eMember) {

			\network\Person::model()->beginTransaction();

				\network\PersonLib::synchronizeMember($eMember);

			\network\Person::model()->commit();

		}

		echo 'Adhésions synchronisées : '.$cMember->count()."\n";

		foreach($this->getNetworks() as $eStructure) {

			$cAffiliation = $this->getAffiliationsMissing($eStructure);

			foreach($cAffiliation as $eAffiliation) {

				$eAffiliation['structureCommunity'] = $eStructure;

				\network\Producer::model()->beginTransaction();

					\network\ProducerLib::synchronizeAffiliation($eAffiliation);

				\network\Producer::model()->commit();

			}

			echo 'Réseau '.$eStructure['id'].', rattachements synchronisés : '.$cAffiliation->count()."\n";

		}

	}

	/**
	 * Les adhésions IN d'un réseau dont la fiche manque ou n'est pas ACTIVE.
	 */
	private function getMembersMissing(): \Collection {

		return \structure\Member::model()
			->select(['user', 'structure'])
			->join(\structure\Structure::model(), 'm1.structure = m2.id')
			->join(\network\Person::model(), 'm1.structure = m3.community AND m1.user = m3.user AND m3.status = '.\network\Person::model()->format(\network\Person::ACTIVE), 'LEFT')
			->where('m1.status', \structure\Member::IN)
			->where('m2.type', \structure\Structure::COMMUNITY)
			->where('m2.communityType', \structure\Structure::NETWORK)
			->where('m3.id IS NULL')
			->getCollection();

	}

	private function getNetworks(): \Collection {

		return \structure\Structure::model()
			->select(['id', 'type', 'communityType'])
			->whereType(\structure\Structure::COMMUNITY)
			->whereCommunityType(\structure\Structure::NETWORK)
			->getCollection();

	}

	/**
	 * Les rattachements encore valides d'un réseau dont la personne qui les a faits n'est pas liée à la fiche de la
	 * ferme. Un rattachement qui ne vaut plus ne se reprend pas : son auteur a quitté le réseau ou la ferme, ou la ferme
	 * est fermée. L'état de la fiche n'entre pas en compte : une ferme que le réseau a retirée garde son lien, et la
	 * reprise, relue à chaque `data/upgrade`, ne doit pas la remettre active.
	 */
	private function getAffiliationsMissing(\structure\Structure $eStructure): \Collection {

		$linked = \network\ProducerPerson::model()
			->select([
				'personUser' => new \Sql('m2.user'),
				'producerStructure' => new \Sql('m3.structureProducer')
			])
			->join(\network\Person::model(), 'm1.person = m2.id')
			->join(\network\Producer::model(), 'm1.producer = m3.id')
			->where('m2.community', $eStructure)
			->getCollection()
			->makeArray(fn($eProducerPerson) => $eProducerPerson['personUser'].'-'.$eProducerPerson['producerStructure']);

		return \structure\AffiliationLib::getByCommunity($eStructure)->find(fn($eAffiliation) => in_array($eAffiliation['user']['id'].'-'.$eAffiliation['structureProducer']['id'], $linked) === FALSE);

	}

};
?>
