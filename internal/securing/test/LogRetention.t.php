<?php
namespace securing;

/**
 * La purge du journal (`LogLib::clean()`, cron de 4 h 17) garde dix ans les traces d'un geste de conformité
 * (`LogSetting::LOG_RETENTION_LEGAL`) et efface les autres au bout de 730 jours, ou de leur durée propre.
 *
 * Le journal vit dans la base de la structure : le test ouvre celle de la F1 du décor, et la transaction de
 * chaque méthode rend la table telle qu'elle était. `clean()` purge toute la table, les lignes de dev comprises,
 * ce que l'annulation rend aussi.
 *
 * Lancement : dev/test package=securing file=LogRetention
 */
class LogRetentionTest extends \dev\TransactionTest {

	const COMMENT = 'LogRetention';

	protected function getTransactionModel(): \ModuleModel {
		return Log::model();
	}

	public function init(): void {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		if($eStructure->empty()) {
			throw new \Exception('Structure de référence #'.\structure\FixtureLib::F1.' introuvable : sème le décor par structure/configure/fixtureAi write=1');
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: TRUE);

	}

	public function testAComplianceTraceOutlivesTheDefault(): void {

		$this->insert(LogSetting::EVENT_FINANCIAL_YEAR_REOPEN, 731);
		$this->insert(LogSetting::EVENT_CASH_VALIDATE, 731);
		$this->insert(LogSetting::EVENT_ACCOUNT_CREATE, 731);

		LogLib::clean();

		$this->assertEquals([LogSetting::EVENT_CASH_VALIDATE, LogSetting::EVENT_FINANCIAL_YEAR_REOPEN], $this->remaining(), 'à 731 jours, la réouverture et la validation de caisse restent, la création d\'un compte part');

	}

	public function testAComplianceTraceGoesAfterTenYears(): void {

		$this->insert(LogSetting::EVENT_FINANCIAL_YEAR_REOPEN, LogSetting::LOG_RETENTION_LEGAL + 1);
		$this->insert(LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, LogSetting::LOG_RETENTION_LEGAL - 1);

		LogLib::clean();

		$this->assertEquals([LogSetting::EVENT_FINANCIAL_YEAR_CLOSE], $this->remaining(), 'passé dix ans, la trace part ; la veille, elle reste');

	}

	public function testOtherDurationsAreUnchanged(): void {

		$this->insert(LogSetting::EVENT_PDP_GET_ACCESS_TOKEN, 91);
		$this->insert(LogSetting::EVENT_ACCOUNT_CREATE, 729);

		LogLib::clean();

		$this->assertEquals([LogSetting::EVENT_ACCOUNT_CREATE], $this->remaining(), 'un jeton part à 91 jours, un événement ordinaire reste avant 730');

	}

	/**
	 * Une trace que l'historique d'un justificatif raconte passe la durée par défaut tant qu'il existe, puis part
	 * à la purge qui suit sa suppression. Une trace de même âge qui ne désigne aucun justificatif part, et une plus
	 * jeune reste.
	 */
	public function testAProofTraceLivesAsLongAsItsProof(): void {

		$eProof = $this->createProof();

		$this->insert(LogSetting::EVENT_PROOF_ATTACH, 731, $eProof);
		$this->insert(LogSetting::EVENT_PROOF_WRITE, 731, $eProof);
		$this->insert(LogSetting::EVENT_PROOF_DETACH, 731, new \proof\Proof());
		$this->insert(LogSetting::EVENT_PROOF_DETACH, 729, new \proof\Proof());

		LogLib::clean();

		$this->assertEquals([LogSetting::EVENT_PROOF_ATTACH, LogSetting::EVENT_PROOF_DETACH, LogSetting::EVENT_PROOF_WRITE], $this->remaining(), 'à 731 jours, les traces d\'un justificatif qui existe restent, celle d\'aucun justificatif part, la plus jeune reste');

		\proof\Proof::model()->delete($eProof);

		LogLib::clean();

		$this->assertEquals([LogSetting::EVENT_PROOF_DETACH], $this->remaining(), 'le justificatif supprimé, ses traces de plus de 730 jours partent');

	}

	/**
	 * Une correction de justificatif est enregistrée sans que la fiche la raconte : elle part à la durée par défaut,
	 * même quand le justificatif existe encore. Une correction plus jeune reste.
	 */
	public function testAProofCorrectionGoesAtTheDefaultDuration(): void {

		$eProof = $this->createProof();

		$this->insert(LogSetting::EVENT_PROOF_CORRECT, 731, $eProof);
		$this->insert(LogSetting::EVENT_PROOF_CORRECT, 729, $eProof);
		$this->insert(LogSetting::EVENT_PROOF_ATTACH, 731, $eProof);

		LogLib::clean();

		$this->assertEquals([LogSetting::EVENT_PROOF_ATTACH, LogSetting::EVENT_PROOF_CORRECT], $this->remaining(), 'à 731 jours, la correction d\'un justificatif qui existe part, son rapprochement reste, la correction de 729 jours reste');

	}

	/**
	 * Une durée propre posée un jour sur un événement de l'historique d'un justificatif ne le fait pas purger comme les
	 * autres : sa trace passe cette durée tant que le justificatif existe. Aucun des trois n'a de durée aujourd'hui,
	 * d'où la table passée à `clean()`. La même table donne une durée à la création d'un compte, qui n'en a pas dans
	 * `LogSetting::EVENTS` : elle part à 400 jours, ce qui prouve que la purge des autres événements lit cette table.
	 */
	public function testAProofTraceWithItsOwnDurationLivesAsLongAsItsProof(): void {

		$events = LogSetting::EVENTS;
		$events[LogSetting::EVENT_PROOF_ATTACH][2] = 400;
		$events[LogSetting::EVENT_ACCOUNT_CREATE][2] = 400;

		$eProof = $this->createProof();

		$this->insert(LogSetting::EVENT_PROOF_ATTACH, 401, $eProof);
		$this->insert(LogSetting::EVENT_PROOF_ATTACH, 399, $eProof);
		$this->insert(LogSetting::EVENT_ACCOUNT_CREATE, 401);
		$this->insert(LogSetting::EVENT_ACCOUNT_CREATE, 399);

		LogLib::clean($events);

		$this->assertEquals([LogSetting::EVENT_ACCOUNT_CREATE, LogSetting::EVENT_PROOF_ATTACH, LogSetting::EVENT_PROOF_ATTACH], $this->remaining(), 'pour une durée de 400 jours, la création d\'un compte de 401 jours part, celle de 399 jours reste, les rapprochements de 401 et 399 jours d\'un justificatif qui existe restent');

		\proof\Proof::model()->delete($eProof);

		LogLib::clean($events);

		$this->assertEquals([LogSetting::EVENT_ACCOUNT_CREATE, LogSetting::EVENT_PROOF_ATTACH], $this->remaining(), 'le justificatif supprimé, le rapprochement de 401 jours part, celui de 399 jours reste');

	}

	/**
	 * Sans build() ni `ProofLib::create()` : le dépôt exige ses fichiers et pousse la lecture dans la file, quand le
	 * cas ne veut qu'une ligne que la purge trouve.
	 */
	private function createProof(): \proof\Proof {

		$eProof = new \proof\Proof([
			'fileName' => 'retention-'.uniqid().'.pdf',
			'type' => \proof\Proof::PDF,
			'size' => 1000,
			'files' => 1,
			'status' => \proof\Proof::ACTIVE,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \proof\ProofLib::getExpiresAt(\structure\Structure::getConnected(), \Clock::date()),
			'reading' => \proof\Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => \proof\Proof::IN,
			'nature' => \proof\Proof::INVOICE,
			'currency' => 'EUR',
			'createdAt' => \Clock::datetime(),
		]);

		\proof\Proof::model()->insert($eProof);

		return $eProof;

	}

	private function insert(string $event, int $days, \proof\Proof $eProof = new \proof\Proof()): void {

		$eLog = new Log([
			'module' => LogSetting::EVENTS[$event][0],
			'event' => $event,
			'proof' => $eProof,
			'data' => [],
			'comment' => self::COMMENT,
			'level' => LogSetting::EVENTS[$event][1],
			'channel' => Log::WEB,
			'doneBy' => new \user\User(),
			// La purge compare à NOW() en SQL : l'âge se pose de la même façon, que setClock() ne déplacerait pas
			'doneAt' => new \Sql('NOW() - INTERVAL '.$days.' DAY'),
		]);

		// Sans build() : la trace n'a aucun champ posté, et le cas veut une date d'effet passée que build() ne poserait
		// pas. La transaction de la méthode l'emporte.
		LogLib::create($eLog);

	}

	private function remaining(): array {

		return Log::model()
			->whereComment(self::COMMENT)
			->sort(['event' => SORT_ASC])
			->getColumn('event');

	}

}
?>
