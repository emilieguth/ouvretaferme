<?php
return new class extends \data\UpgradeLib {

	/**
	 * La dev porte des échéances notées réglées avant que la note crédite la cagnotte, sous des contrats
	 * réglés en dehors de Ouvretaferme : la reprise `2026-11-25-amap-echeancier-reprise` refuse alors
	 * d'écrire, une telle note comptant dans l'enveloppe un argent que la cagnotte n'a jamais reçu. La
	 * production n'en porte aucune. Ces notes, des données de test, s'effacent par le geste du
	 * producteur, `SubscriptionPaymentLib::unpay()`, qui ne rend rien à une cagnotte qu'elles n'ont pas
	 * créditée.
	 */
	const SERVERS = 'dev';

	// La valeur en base et non `Contract::OUTSIDE` : refonte-L3 retire la constante du modèle, et
	// `data/upgrade` charge encore ce script après lui, à chaque passage. Une base qui porte encore
	// `outside` se reprend depuis un commit d'avant refonte-L3 (1345442bcf, refonte-L2r) : toute
	// l'installation à ce commit, `data/upgrade` jusqu'à `2026-11-26-amap-facture-reprise`, puis retour
	// à la tête. Restaurer ce seul script ne suffit pas : il passerait par les Lib de refonte-L3, dont
	// les `match` ne connaissent plus `outside`.
	const OUTSIDE = 'outside';

	public function check(): bool {
		return $this->getPayments()->empty();
	}

	public function run(): void {

		// Les Lib de refonte-L3 ne connaissent plus `outside`, et `Contract::isScheduleMode()` le lirait
		// sans erreur hors de l'échéancier : l'effacement passerait par eux sur des notes qu'ils ne savent
		// plus lire.
		if(in_array(self::OUTSIDE, \amap\Contract::model()->getPropertyEnum('paymentMode'), TRUE) === FALSE) {
			throw new \Exception('Payment mode outside is no longer declared by the model, the script must be played from a commit before refonte-L3 (1345442bcf), nothing is written');
		}

		$cSubscriptionPayment = $this->getPayments();

		$this->unpay($cSubscriptionPayment);

		echo 'notes effacées '.$cSubscriptionPayment->count()."\n";

	}

	/** Les échéances notées sans ligne de cagnotte, sous le mode effectif `outside`. */
	public function getPayments(): \Collection {

		return \amap\SubscriptionPayment::model()
			->join(\amap\Subscription::model(), 'm1.subscription = m2.id')
			->join(\amap\Contract::model(), 'm2.contract = m3.id')
			->select([
				'id' => new \Sql('m1.id', 'int'),
				'subscription' => ['customerProducer']
			])
			->where(new \Sql('IFNULL(m2.paymentMode, m3.paymentMode) = "'.self::OUTSIDE.'"'))
			->where('m1.paidAt IS NOT NULL')
			->where('m1.wallet IS NULL')
			->getCollection(NULL, NULL, 'id');

	}

	public function unpay(\Collection $cSubscriptionPayment): void {

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			\amap\SubscriptionPaymentLib::unpay($eSubscriptionPayment);
		}

	}

};
?>
