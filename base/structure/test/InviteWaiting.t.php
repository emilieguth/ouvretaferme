<?php
namespace structure;

/**
 * Une invitation attend tant que personne ne s'en est servi : en cours, jamais utilisée, ni épuisée
 * ni expirée. Un lien reste en cours après chaque arrivée (`InviteLib::accept()`), et sans limite il
 * ne s'épuise jamais : compté tant qu'il est en cours, il attendrait pour toujours. Une invitation
 * expirée sort du compte dès le lendemain de sa date, sans attendre son nettoyage
 * (`InviteLib::clean()`). Décidé le 2026-11-18, pour les producteurs comme pour les administrateurs.
 *
 * Décor : l'AMAP A1 de `FixtureLib`, qui existe en dev comme en production, et ses rôles. Les
 * invitations sont écrites dans une transaction par méthode, annulée en `tearDown()` (`\dev\TransactionTest`), et les comptes
 * se lisent en écart à ce que l'AMAP avait déjà.
 *
 * Lancement : dev/test package=structure file=InviteWaiting
 */
class InviteWaitingTest extends \dev\TransactionTest {

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL = 'zztest.invitation.attente@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return Invite::model();
	}

	public function testProducerInvitesWaitUntilFirstUse(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$this->assertWaiting($eStructure, 'producer', fn() => InviteLib::countMembersByRoleFqn($eStructure, 'producer'));

	}

	public function testAdminInvitesWaitUntilFirstUse(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$this->assertWaiting($eStructure, 'admin', fn() => InviteLib::countAdminsByStructure($eStructure));

	}

	public function testListMatchesCount(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$this->setClock('2026-11-18 12:00:00');

		// La plus récente est créée la première : la liste ne rend l'ordre attendu que si elle trie.
		$this->createInvite($eStructure, 'producer', email: self::EMAIL, createdAt: '2026-11-10 09:00:00');
		$this->createInvite($eStructure, 'producer', createdAt: '2026-11-05 09:00:00');
		$this->createInvite($eStructure, 'producer', used: 3);
		$this->createInvite($eStructure, 'producer', expiresAt: '2026-11-17');

		$cInvite = InviteLib::getWaitingByRoleFqn($eStructure, 'producer');

		$this->assertEquals(InviteLib::countMembersByRoleFqn($eStructure, 'producer'), $cInvite->count(), 'la liste des producteurs invités compte ce que le compte compte');
		$this->assertEquals(1, $cInvite->find(fn(Invite $eInvite) => $eInvite['email'] === self::EMAIL)->count(), 'et porte l\'adresse de l\'invitation');

		$createdAtSeeded = ['2026-11-05 09:00:00', '2026-11-10 09:00:00'];
		$createdAt = array_values(array_filter($cInvite->getColumn('createdAt'), fn(string $date) => in_array($date, $createdAtSeeded, TRUE)));

		$this->assertEquals($createdAtSeeded, $createdAt, 'de la plus ancienne à la plus récente');

	}

	/**
	 * L'accueil d'un groupe compte les invitations sans réponse (`InviteLib::getWaitingAddressedByStructure()`) :
	 * un lien à partager, que personne n'a reçu, n'y entre pas, même jamais utilisé.
	 */
	public function testAddressedLeavesLinksOut(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$this->setClock('2026-11-18 12:00:00');

		$before = InviteLib::getWaitingAddressedByStructure($eStructure)->getIds();

		$this->createInvite($eStructure, 'admin', email: self::EMAIL, createdAt: '2026-11-10 09:00:00');
		$this->createInvite($eStructure, 'admin', createdAt: '2026-11-05 09:00:00');
		$this->createInvite($eStructure, 'admin', email: 'zztest.invitation.expiree@example.org', expiresAt: '2026-11-17');

		$cInviteNew = InviteLib::getWaitingAddressedByStructure($eStructure)->find(fn(Invite $eInvite) => in_array($eInvite['id'], $before, TRUE) === FALSE);

		// Le compte d'abord : `getColumn('email')` tait une adresse vide, le lien n'y paraîtrait pas.
		$this->assertEquals(1, $cInviteNew->count(), 'seule l\'invitation envoyée à une adresse et pas expirée attend sa réponse, le lien jamais utilisé n\'y entre pas');
		$this->assertEquals([self::EMAIL], array_values($cInviteNew->getColumn('email')), 'et c\'est celle de l\'adresse');

	}

	/**
	 * Chaque cas ajoute une invitation au rôle `$fqn` et dit de combien le compte avance.
	 */
	private function assertWaiting(Structure $eStructure, string $fqn, \Closure $count): void {

		$this->setClock('2026-11-18 12:00:00');

		$cases = [
			[1, 'une invitation à une adresse, jamais acceptée, attend', ['email' => self::EMAIL]],
			[1, 'un lien jamais utilisé attend', []],
			[0, 'un lien sans limite qui a servi trois fois n\'attend plus personne', ['used' => 3]],
			[0, 'un lien limité à dix qui a servi trois fois non plus', ['limit' => 10, 'used' => 3]],
			[0, 'un lien épuisé non plus', ['limit' => 3, 'used' => 3]],
			[0, 'un lien limité à zéro n\'a jamais rien attendu', ['limit' => 0]],
			[0, 'une invitation expirée hier non plus', ['expiresAt' => '2026-11-17']],
			[1, 'une invitation qui expire aujourd\'hui attend encore', ['expiresAt' => '2026-11-18']]
		];

		foreach($cases as [$expected, $message, $values]) {

			$before = $count();

			if($this->createInvite($eStructure, $fqn, ...$values) === FALSE) {
				return;
			}

			$this->assertEquals($expected, $count() - $before, $fqn.' : '.$message);

		}

	}

	/**
	 * Une invitation au rôle `$fqn`, à une adresse ou par lien.
	 */
	private function createInvite(Structure $eStructure, string $fqn, ?string $email = NULL, ?int $limit = NULL, int $used = 0, ?string $expiresAt = NULL, ?string $createdAt = NULL): bool {

		$eInvite = new Invite([
			'structure' => $eStructure,
			'type' => Invite::MEMBER,
			'memberRole' => RoleLib::getOne($eStructure, $fqn),
			'email' => $email,
			'limit' => $limit,
			'notifyEmail' => FALSE,
			'sendMail' => FALSE
		]);

		// Sans `build()`, dont `memberSection.check` attend la liste des sous-groupes que seul l'écran prépare : le décor ne pose qu'un rôle, une adresse et une limite, que les comptes lisent.
		InviteLib::create($eInvite);

		// L'AMAP refuse une invitation de producteur quand elle est pleine (`\amap\ProducerLib::isFull()`, dans `InviteLib::create()`), et rien n'est écrit.
		if($this->assertDecorPresent($eInvite->offsetExists('id'), 'l\'AMAP A1 accepte une invitation '.$fqn) === FALSE) {
			return FALSE;
		}

		// Sans `build()` : seule l'arrivée par le lien fait avancer `used`, le décor le pose comme si le lien avait servi.
		$eInvite['used'] = $used;
		// Sans `build()`, qui refuse une date passée : le décor pose l'invitation telle que le temps l'a laissée.
		$eInvite['expiresAt'] = $expiresAt;
		InviteLib::update($eInvite, ['used', 'expiresAt']);

		if($createdAt !== NULL) {
			// Sans `build()` : la date de création se pose à l'insertion, le décor la recule pour que deux invitations ne naissent pas dans la même seconde.
			$eInvite['createdAt'] = $createdAt;
			InviteLib::update($eInvite, ['createdAt']);
		}

		return TRUE;

	}

	private function getAmap(): Structure {

		$eStructure = Structure::model()
			->select(Structure::getSelection())
			->whereId(FixtureLib::A1)
			->get();

		$present = (
			$eStructure->notEmpty() and
			$eStructure->isAmap() and
			RoleLib::getOne($eStructure, 'producer')->notEmpty() and
			RoleLib::getOne($eStructure, 'admin')->notEmpty()
		);

		if($this->assertDecorPresent($present, 'l\'AMAP A1, avec ses rôles Producteur et Administrateur') === FALSE) {
			return new Structure();
		}

		return $eStructure;

	}

}
?>
