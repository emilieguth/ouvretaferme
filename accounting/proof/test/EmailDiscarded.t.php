<?php
namespace proof;

/**
 * La trace des e-mails reçus (`company\ProofEmailHistory`), avec leur expéditeur et leur note de spam : chaque e-mail
 * que la réception écarte sans écrire de ligne dans une structure, avec son motif, et ceux qu'elle accepte. Un rejeu
 * de Brevo n'écrit pas deux fois, une valeur hors de la table ne fait pas échouer la réception, la journée plafonne les
 * refus, et la passe horaire retire ce qui a plus de trois mois.
 *
 * La table est en base commune, que la transaction du test couvre aussi.
 *
 * Lancement : dev/test package=proof file=EmailDiscarded
 */
class EmailDiscardedTest extends EmailFixtureTest {

	public function testAnUnknownCodeIsTracedWithoutStructure(): void {

		$recipient = 'Exemple-zzzzzzzz@'.mb_strtoupper(ProofSetting::EMAIL_DOMAIN);

		$payload = $this->getPayload('email-attachment', [
			'Recipients' => ['camille.copie@example.org', $recipient, 'autre-yyyyyyyy@'.ProofSetting::EMAIL_DOMAIN],
			'SpamScore' => 1.5,
		]);

		$this->assertEquals([], $this->receive($payload), 'rien n\'est traité');

		$cProofEmailHistory = $this->getTraces($payload);

		$this->assertEquals(1, $cProofEmailHistory->count(), 'une seule trace pour l\'e-mail, quel que soit le nombre d\'adresses inventées');

		$eProofEmailHistory = $cProofEmailHistory->first();

		$this->assertEquals(
			[\company\ProofEmailHistory::UNKNOWN_ADDRESS, mb_strtolower($recipient), 'camille@example.org', 1.5, TRUE, TRUE],
			[$eProofEmailHistory['reason'], $eProofEmailHistory['recipient'], $eProofEmailHistory['fromEmail'], $eProofEmailHistory['spamScore'], $eProofEmailHistory['structure']->empty(), $eProofEmailHistory['proofAddress']->empty()],
			'le premier destinataire du domaine, jamais celui en copie hors du domaine, et aucune structure'
		);

	}

	public function testAnEmailWithoutDepositAddressKeepsNoRecipient(): void {

		$payload = $this->getPayload('email-attachment', ['Recipients' => ['camille.copie@example.org']]);

		$this->receive($payload);

		$eProofEmailHistory = $this->getTraces($payload)->first();

		$this->assertEquals(
			[\company\ProofEmailHistory::NO_RECIPIENT, NULL],
			[$eProofEmailHistory['reason'], $eProofEmailHistory['recipient']],
			'l\'adresse d\'un tiers hors du domaine n\'est pas gardée'
		);

	}

	public function testASpamIsTracedOnItsAddress(): void {

		$payload = $this->getPayload('email-attachment', ['SpamScore' => ProofSetting::EMAIL_SPAM_SCORE + 0.1]);

		$this->assertEquals([], $this->receive($payload), 'rien n\'est traité');

		$eProofEmailHistory = $this->getTraces($payload)->first();

		$this->assertEquals(
			[\company\ProofEmailHistory::SPAM, $this->eProofAddress['id'], $this->getStructureFull()['id'], NULL, 'camille@example.org', ProofSetting::EMAIL_SPAM_SCORE + 0.1],
			[$eProofEmailHistory['reason'], $eProofEmailHistory['proofAddress']['id'], $eProofEmailHistory['structure']['id'], $eProofEmailHistory['recipient'], $eProofEmailHistory['fromEmail'], $eProofEmailHistory['spamScore']],
			'l\'adresse connue en référence, jamais son texte qui porte le code'
		);

		$this->receive($payload);

		$this->assertEquals(1, $this->getTraces($payload)->count(), 'Brevo rejoue l\'appel : pas de seconde trace');

	}

	public function testAnEmailWithoutSenderIsTraced(): void {

		$payload = $this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => NULL]]);

		$this->assertEquals([], $this->receive($payload), 'rien n\'est traité');

		$eProofEmailHistory = $this->getTraces($payload)->first();

		$this->assertEquals(
			[\company\ProofEmailHistory::NO_SENDER, NULL],
			[$eProofEmailHistory['reason'], $eProofEmailHistory['fromEmail']],
			'le motif, sans expéditeur'
		);

	}

	public function testAStructureWithoutProofsIsTraced(): void {

		// Une ferme de formation n'accepte pas les dépôts (`ProofAddressLib::acceptStructure()`). Aucun écran ne
		// change le type d'une structure, `build()` n'a rien à vérifier ici : la transaction du test l'annule.
		\structure\Structure::model()->update($this->getStructureFull(), ['producerType' => \structure\Structure::TRAINING]);

		$payload = $this->getPayload('email-attachment');

		$this->assertEquals([], $this->receive($payload), 'rien n\'est traité');

		$eProofEmailHistory = $this->getTraces($payload)->first();

		$this->assertEquals(
			[\company\ProofEmailHistory::CLOSED, $this->getStructureFull()['id'], 'camille@example.org'],
			[$eProofEmailHistory['reason'], $eProofEmailHistory['structure']['id'], $eProofEmailHistory['fromEmail']],
			'la structure qui refuse les dépôts est nommée'
		);

	}

	public function testAnAcceptedEmailKeepsItsSender(): void {

		$payload = $this->getPayload('email-attachment', ['SpamScore' => ProofSetting::EMAIL_SPAM_SCORE]);

		$this->assertEquals(1, count($this->receive($payload)), 'au seuil, l\'e-mail est importé');

		$cProofEmailHistory = $this->getTraces($payload);

		$this->assertEquals(1, $cProofEmailHistory->count(), 'une trace');

		$eProofEmailHistory = $cProofEmailHistory->first();

		$this->assertEquals(
			[NULL, 'camille@example.org', (float)ProofSetting::EMAIL_SPAM_SCORE, $this->eProofAddress['id']],
			[$eProofEmailHistory['reason'], $eProofEmailHistory['fromEmail'], $eProofEmailHistory['spamScore'], $eProofEmailHistory['proofAddress']['id']],
			'accepté : la note et l\'expéditeur, que l\'administration ne lirait pas dans la base de la structure'
		);

		$this->receive($payload);

		$this->assertEquals(1, $this->getTraces($payload)->count(), 'Brevo rejoue l\'appel : pas de seconde trace');

	}

	public function testAnEmailOverTheDailyLimitIsNotTraced(): void {

		for($email = $this->countEmails(); $email < ProofSetting::EMAIL_PER_DAY; $email++) {

			// Hors build() : le décor remplit la journée de lignes que build() accepterait telles quelles
			EmailLib::create(new Email([
				'messageKey' => sha1(random_bytes(16)),
				'fromEmail' => 'decor@example.org',
			]));

		}

		$payload = $this->getPayload('email-attachment');

		$emails = $this->receive($payload, [self::TOKEN => FALSE]);

		$this->assertEquals(EmailLib::LIMIT, $emails[0]['reason'], 'contrôle du décor : le plafond du jour est atteint');
		$this->assertEquals(0, $this->getTraces($payload)->count(), 'sa ligne dans la structure est sa trace : rien ne bornerait celle du journal');

	}

	public function testOutOfRangeValuesDoNotStopTheReception(): void {

		$from = str_repeat('a', 300)."\xff@example.org";

		$payload = $this->getPayload('email-attachment', [
			'Recipients' => ['exemple-zzzzzzzz@'.ProofSetting::EMAIL_DOMAIN],
			'From' => ['Name' => NULL, 'Address' => $from],
			'SpamScore' => 5000,
		]);

		$this->assertEquals([], $this->receive($payload), 'l\'adresse inconnue écarte l\'e-mail, sans exception');

		$eProofEmailHistory = $this->getTraces($payload)->first();

		$this->assertEquals(
			[\company\ProofEmailHistory::model()->getPropertyRange('fromEmail')[1], TRUE, \company\ProofEmailHistory::model()->getPropertyRange('spamScore')[1]],
			[mb_strlen($eProofEmailHistory['fromEmail']), mb_check_encoding($eProofEmailHistory['fromEmail'], 'UTF-8'), $eProofEmailHistory['spamScore']],
			'l\'expéditeur coupé et rendu lisible, la note ramenée à ce que la colonne accepte'
		);

	}

	public function testAValueRefusedByBuildDoesNotStopTheReception(): void {

		$payload = $this->getPayload('email-attachment', [
			'Recipients' => ['exemple-zzzzzzzz@'.ProofSetting::EMAIL_DOMAIN],
		]);

		$refused = NULL;

		try {
			\company\ProofEmailHistoryLib::trace(new \company\ProofEmailHistory(['structure' => new \structure\Structure(), 'proofAddress' => new \company\ProofAddress()]), [
				'recipient' => NULL,
				'fromEmail' => NULL,
				'spamScore' => NULL,
				'reason' => 'motif-inconnu',
				'messageKey' => sha1(first($payload['items'][0]['Uuid'])),
			]);
		} catch(\FailAction $e) {
			$refused = $e;
		}

		$this->assertEquals([TRUE, 0], [$refused !== NULL, $this->getTraces($payload)->count()], 'build() refuse un motif hors de l\'enum, et rien n\'est écrit');

		// La réception n'a pas de chemin qui pose un motif hors de l'enum : la trace est appelée telle que `receive()` l'appelle
		$trace = new \ReflectionMethod(EmailLib::class, 'trace');
		$trace->invoke(NULL, $payload['items'][0], 'motif-inconnu');

		$this->assertEquals(0, $this->getTraces($payload)->count(), 'le refus reste dans la trace, sans exception pour la réception');

	}

	public function testTheRefusalsOfADayAreCapped(): void {

		for($refusal = 0; $refusal < \company\ProofEmailHistoryLib::REFUSED_PER_DAY; $refusal++) {

			// Le décor du plafond : des refus déjà tracés aujourd'hui, sans passer par cinq cents réceptions
			\company\ProofEmailHistoryLib::create(new \company\ProofEmailHistory([
				'reason' => \company\ProofEmailHistory::NO_RECIPIENT,
				'messageKey' => sha1('plafond-'.$refusal),
			]));

		}

		$payload = $this->getPayload('email-attachment', ['SpamScore' => ProofSetting::EMAIL_SPAM_SCORE + 1]);

		$this->receive($payload);

		$this->assertEquals(0, $this->getTraces($payload)->count(), 'au-delà du plafond, un refus n\'est plus tracé');

		$payload = $this->getPayload('email-attachment');

		$this->receive($payload);

		$this->assertEquals(1, $this->getTraces($payload)->count(), 'un e-mail accepté l\'est toujours');

	}

	public function testOldTracesAreCleaned(): void {

		$payload = $this->getPayload('email-attachment', ['SpamScore' => ProofSetting::EMAIL_SPAM_SCORE + 1]);
		$this->receive($payload);

		$this->setClock(\Clock::now()->modify('+'.\company\ProofEmailHistoryLib::MONTHS.' months')->modify('-1 day')->format('Y-m-d H:i:s'));

		\company\ProofEmailHistoryLib::clean();

		$this->assertEquals(1, $this->getTraces($payload)->count(), 'gardée trois mois');

		$this->setClock(\Clock::now()->modify('+2 days')->format('Y-m-d H:i:s'));

		\company\ProofEmailHistoryLib::clean();

		$this->assertEquals(0, $this->getTraces($payload)->count(), 'retirée ensuite');

	}

	public function testTheAdminCountsEachReason(): void {

		$this->receive($this->getPayload('email-attachment', ['SpamScore' => ProofSetting::EMAIL_SPAM_SCORE + 1]));
		$this->receive($this->getPayload('email-attachment'));

		$search = new \Search(['id' => $this->getStructureFull()['id']]);

		$counts = \company\ProofEmailHistoryLib::countForAdmin($search);

		$this->assertEquals(
			[1, 1, 2],
			[$counts['reasons'][\company\ProofEmailHistoryLib::ACCEPTED], $counts['reasons'][\company\ProofEmailHistory::SPAM], $counts['total']],
			'un accepté, un spam'
		);

		$search->set('reason', \company\ProofEmailHistoryLib::ACCEPTED);

		$cProofEmailHistory = \company\ProofEmailHistoryLib::getForAdmin($search, 0);

		$this->assertEquals(
			[1, 1, NULL, 'camille@example.org'],
			[\company\ProofEmailHistoryLib::countForAdmin($search)['total'], $cProofEmailHistory->count(), $cProofEmailHistory->first()['reason'], $cProofEmailHistory->first()['fromEmail']],
			'le filtre des acceptés ne garde que les acceptés, avec leur expéditeur'
		);

	}

	private function getTraces(array $payload): \Collection {

		return \company\ProofEmailHistory::model()
			->select(\company\ProofEmailHistory::getSelection())
			->whereMessageKey(sha1(first($payload['items'][0]['Uuid'])))
			->getCollection();

	}

}
?>
