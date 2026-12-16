<?php
namespace selling;

/**
 * Les ventes en cours que les postes de caisse partagent (lot R17) et se transfèrent (lot R18). Une vente en cours
 * vit sur l'appareil qui la saisit : la ligne d'ici en est la copie, que les autres écrans lisent, et qui s'efface
 * quand l'appareil ne la porte plus. Le serveur ne la reçoit jamais comme une vente : elle n'a ni numéro, ni sceau,
 * ni règlement encaissé. Seul l'envoi de la vente qu'elle devient la désigne, hors de la forme scellée, pour qu'elle
 * quitte la liste à sa réception (closeSold()).
 *
 * Une vente transférée garde sur sa ligne le poste qui l'a donnée et l'id qu'elle y portait (`transferredFrom`,
 * `transferredDraft`). C'est la pierre tombale qui empêche un partage tardif de ce poste de la recréer : elle survit
 * à la vente, ligne OPEN sans `draft` que plus aucune liste ne lit, jusqu'à la fin de l'un des deux postes.
 *
 * Une vente enregistrée depuis le panneau de clôture pendant que son poste se tait (closeRecorded()) laisse la même
 * pierre tombale, qui désigne alors son propre poste : la tablette qui revient l'efface comme une vente transférée.
 */
class MarketDeviceDraftLib extends MarketDeviceDraftCrud {

	public static function getPropertiesShare(): array {
		return ['draft', 'revision', 'startedAt', 'customer', 'total', 'content'];
	}

	public static function update(MarketDeviceDraft $e, array $properties): void {

		$e['updatedAt'] = MarketDeviceDraft::model()->now();
		$properties[] = 'updatedAt';

		parent::update($e, $properties);

	}

	/**
	 * Partage les ventes en cours que le poste porte, la liste entière à chaque fois : une vente absente de la liste
	 * a été payée ou supprimée sur l'appareil. Le partage vaut signe de vie du poste (`signaledAt`), même vide.
	 *
	 * Une vente se réécrit seulement si sa révision dépasse celle de la ligne, que deux onglets du même appareil ne
	 * font jamais reculer. Une vente qui porte `transfer`, l'id de la ligne qu'un autre poste lui a transférée, prend
	 * cette ligne. Une vente que ce poste a transférée ne se recrée pas, et revient dans `transferred`. Celles qui
	 * vivent chez un autre poste, données par ce poste (transfer()) ou prises pendant son silence (pull()), reviennent
	 * aussi dans `taken` : l'appareil sait lesquelles il a données, et dit les autres au vendeur.
	 *
	 * Une vente sans ligne, celle que « Nouvelle vente » vient d'ouvrir, ne se partage pas : il n'y a rien à en lire
	 * ailleurs. Elle compte comme absente de la liste, sans la refuser, parce qu'un seul refus fait tomber tout le
	 * partage et le signe de vie du poste, qui se lirait alors sans réseau. L'appareil ne l'envoie plus, mais une
	 * version d'avant le lot brouillon-recu l'envoie encore.
	 *
	 * Un refus est posé en fail et rend un tableau vide.
	 *
	 * @return array{shared: array<int, int>, transferred: int[], taken: int[], cMarketDeviceDraftReceived: \Collection}
	 */
	public static function share(MarketDevice $eMarketDevice, mixed $drafts): array {

		$eMarketDevice->expects(['id', 'structure', 'market' => ['structure']]);

		if(self::acceptDrafts($drafts) === FALSE) {
			MarketDeviceDraft::fail('drafts.check');
			return [];
		}

		$drafts = array_values(array_filter($drafts, fn(array $draft): bool => $draft['items'] !== []));

		// Les révisions se lisent avant de construire : seule une vente qui a changé depuis le partage précédent se
		// juge, et sous le verrou, la révision se relit avant d'écrire
		$revisions = MarketDeviceDraft::model()
			->select(['draft', 'revision'])
			->whereMarketDevice($eMarketDevice)
			->whereDraft('IN', array_column($drafts, 'id'))
			->getCollection()
			->getColumn('revision', 'draft');

		$cMarketDeviceDraftBuilt = new \Collection();

		foreach($drafts as $draft) {

			// Une vente reçue par transfert porte encore `transfer` une fois sa ligne prise : sa ligne au poste suffit
			// alors à la juger comme les autres
			if(($revisions[$draft['id']] ?? 0) >= $draft['revision']) {
				continue;
			}

			$eMarketDeviceDraft = self::build($eMarketDevice, $draft);

			if($eMarketDeviceDraft->empty()) {
				return [];
			}

			$cMarketDeviceDraftBuilt[$draft['id']] = $eMarketDeviceDraft;

		}

		$transfers = array_filter(array_column($drafts, 'transfer', 'id'), fn(mixed $transfer): bool => $transfer !== NULL);

		$shared = [];
		$transferred = [];
		$taken = [];

		MarketDeviceDraft::model()->beginTransaction();

		try {

			$eMarketDeviceLocked = self::lockMarketDevices(new \Collection([$eMarketDevice['id'] => $eMarketDevice]))[$eMarketDevice['id']] ?? new MarketDevice();

			if(
				$eMarketDeviceLocked->empty() or
				$eMarketDeviceLocked->acceptSharing() === FALSE
			) {
				MarketDeviceDraft::model()->commit();
				MarketDevice::fail('service.required');
				return [];
			}

			$eMarketDeviceLocked['signaledAt'] = MarketDevice::model()->now();

			MarketDeviceLib::update($eMarketDeviceLocked, ['signaledAt']);

			$cMarketDeviceDraft = MarketDeviceDraft::model()
				->select(['id', 'draft', 'revision', 'status', 'transferredFrom', 'transferredDraft'])
				->whereMarketDevice($eMarketDevice)
				->option('for-update')
				->getCollection(index: 'id');

			$cMarketDeviceDraftByDraft = $cMarketDeviceDraft->find(fn(MarketDeviceDraft $eMarketDeviceDraft) => $eMarketDeviceDraft['draft'] !== NULL);
			$draftsLocked = array_flip($cMarketDeviceDraftByDraft->getColumn('draft'));
			$idsByDraft = array_combine($cMarketDeviceDraftByDraft->getColumn('draft'), $cMarketDeviceDraftByDraft->getIds());

			$cMarketDeviceDraftTombstone = MarketDeviceDraft::model()
				->select(['marketDevice', 'transferredDraft'])
				->whereTransferredFrom($eMarketDevice)
				->whereTransferredDraft('IN', array_column($drafts, 'id'))
				->getCollection();

			$tombstones = $cMarketDeviceDraftTombstone->getColumn('transferredDraft');

			// Une pierre tombale restée au poste est celle d'une vente enregistrée à la clôture (closeRecorded()), ou
			// d'une vente qui lui revient faute d'avoir été prise (deleteByMarketDevice()) : aucune n'est partie ailleurs
			$taken = array_values(array_unique($cMarketDeviceDraftTombstone
				->find(fn(MarketDeviceDraft $eMarketDeviceDraft) => $eMarketDeviceDraft['marketDevice']->is($eMarketDevice) === FALSE)
				->getColumn('transferredDraft')));

			foreach($drafts as $draft) {

				$id = $draft['id'];

				if(in_array($id, $tombstones, TRUE)) {
					$transferred[] = $id;
					continue;
				}

				$eMarketDeviceDraftBuilt = $cMarketDeviceDraftBuilt[$id] ?? new MarketDeviceDraft();

				// La ligne reçue par transfert devient la vente que l'appareil a créée pour elle
				$transfer = $transfers[$id] ?? NULL;

				if(
					$transfer !== NULL and
					isset($draftsLocked[$id]) === FALSE and
					$cMarketDeviceDraft->offsetExists($transfer) and
					$cMarketDeviceDraft[$transfer]->isTransferred()
				) {

					$eMarketDeviceDraft = $cMarketDeviceDraft[$transfer];
					$eMarketDeviceDraft->merge($eMarketDeviceDraftBuilt->extracts(self::getPropertiesShare()));
					$eMarketDeviceDraft['status'] = MarketDeviceDraft::OPEN;

					self::update($eMarketDeviceDraft, [...self::getPropertiesShare(), 'status']);

					$draftsLocked[$id] = TRUE;
					$idsByDraft[$id] = $eMarketDeviceDraft['id'];
					$shared[$id] = $eMarketDeviceDraft['revision'];

					continue;

				}

				if(isset($draftsLocked[$id])) {

					$eMarketDeviceDraft = $cMarketDeviceDraft[$idsByDraft[$id]];

					if(
						$eMarketDeviceDraftBuilt->notEmpty() and
						$eMarketDeviceDraftBuilt['revision'] > $eMarketDeviceDraft['revision']
					) {

						$eMarketDeviceDraft->merge($eMarketDeviceDraftBuilt->extracts(self::getPropertiesShare()));

						self::update($eMarketDeviceDraft, self::getPropertiesShare());

					}

					$shared[$id] = $eMarketDeviceDraft['revision'];

					continue;

				}

				// Une vente qui n'a pas été construite était là au partage précédent : elle s'est effacée depuis, sous
				// le verrou d'un autre onglet, et se recrée au prochain partage avec sa révision
				if($eMarketDeviceDraftBuilt->notEmpty()) {

					self::create($eMarketDeviceDraftBuilt);

					$idsByDraft[$id] = $eMarketDeviceDraftBuilt['id'];
					$shared[$id] = $eMarketDeviceDraftBuilt['revision'];

				}

			}

			$sentDrafts = array_flip(array_column($drafts, 'id'));

			// Une vente que le poste a donnée puis reprise porte sa propre pierre tombale, qui fait effacer à l'appareil
			// la copie qu'il aurait gardée du don. La copie effacée, la pierre tombale n'a plus rien à dire, et la ligne
			// qui la garderait une fois vendue se lirait comme une vente enregistrée à la clôture (getSilentByMarket())
			foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {

				if(
					$eMarketDeviceDraft['status'] === MarketDeviceDraft::OPEN and
					$eMarketDeviceDraft['draft'] !== NULL and
					$eMarketDeviceDraft['transferredFrom']->notEmpty() and
					$eMarketDeviceDraft['transferredFrom']->is($eMarketDevice) and
					isset($sentDrafts[$eMarketDeviceDraft['transferredDraft']]) === FALSE
				) {

					$eMarketDeviceDraft['transferredFrom'] = new MarketDevice();
					$eMarketDeviceDraft['transferredDraft'] = NULL;

					self::update($eMarketDeviceDraft, ['transferredFrom', 'transferredDraft']);

				}

			}

			foreach($cMarketDeviceDraftByDraft as $eMarketDeviceDraft) {

				if(
					$eMarketDeviceDraft['status'] === MarketDeviceDraft::OPEN and
					isset($sentDrafts[$eMarketDeviceDraft['draft']]) === FALSE
				) {
					self::close($eMarketDevice, $eMarketDeviceDraft);
				}

			}

			MarketDeviceDraft::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceDraft::model()->rollBack();

			throw $exception;

		}

		return [
			'shared' => $shared,
			'transferred' => $transferred,
			'taken' => $taken,
			'cMarketDeviceDraftReceived' => self::getReceivedByMarketDevice($eMarketDevice),
		];

	}

	/**
	 * Transfère la vente en cours `$draft` du poste `$eMarketDevice` au poste `$eMarketDeviceTarget`, du même marché.
	 * La vente s'écrit telle que l'appareil l'envoie, puis passe au destinataire, qui la prend à son partage suivant.
	 *
	 * Les deux postes se verrouillent ensemble, par id croissant, et se jugent sur les lignes verrouillées. Une vente
	 * déjà transférée par ce poste se rend telle quelle, que la réponse du premier transfert se soit perdue ou non.
	 * Un refus est posé en fail et rend une vente vide.
	 */
	public static function transfer(MarketDevice $eMarketDevice, MarketDevice $eMarketDeviceTarget, mixed $draft): MarketDeviceDraft {

		$eMarketDevice->expects(['id', 'structure', 'market' => ['structure']]);

		if(
			is_array($draft) === FALSE or
			array_key_exists('transfer', $draft) or
			self::acceptDrafts([$draft]) === FALSE
		) {
			MarketDeviceDraft::fail('drafts.check');
			return new MarketDeviceDraft();
		}

		$eMarketDeviceDraftBuilt = self::build($eMarketDevice, $draft);

		if($eMarketDeviceDraftBuilt->empty()) {
			return new MarketDeviceDraft();
		}

		// Une carte payée au TPE se rapproche de la vente sur le poste qui l'a encaissée (MarketDeviceLib::buildContent())
		if(MarketDeviceLib::getCheckoutPositions($eMarketDeviceDraftBuilt['content']) !== []) {
			MarketDeviceDraft::fail('transfer.card');
			return new MarketDeviceDraft();
		}

		if($eMarketDeviceTarget->empty()) {
			MarketDeviceDraft::fail('target.check', [$eMarketDeviceTarget]);
			return new MarketDeviceDraft();
		}

		MarketDeviceDraft::model()->beginTransaction();

		try {

			$cMarketDeviceLocked = self::lockMarketDevices(new \Collection([
				$eMarketDevice['id'] => $eMarketDevice,
				$eMarketDeviceTarget['id'] => $eMarketDeviceTarget,
			]));

			$eMarketDeviceLocked = $cMarketDeviceLocked[$eMarketDevice['id']] ?? new MarketDevice();

			if(
				$eMarketDeviceLocked->empty() or
				$eMarketDeviceLocked->acceptSharing() === FALSE
			) {
				MarketDeviceDraft::model()->commit();
				MarketDevice::fail('service.required');
				return new MarketDeviceDraft();
			}

			$eMarketDeviceDraftTransferred = MarketDeviceDraft::model()
				->select(MarketDeviceDraft::getSelection())
				->whereTransferredFrom($eMarketDevice)
				->whereTransferredDraft($eMarketDeviceDraftBuilt['draft'])
				->get();

			if($eMarketDeviceDraftTransferred->notEmpty()) {
				MarketDeviceDraft::model()->commit();
				return $eMarketDeviceDraftTransferred;
			}

			$eMarketDeviceTargetLocked = $cMarketDeviceLocked[$eMarketDeviceTarget['id']] ?? new MarketDevice();

			if(
				$eMarketDeviceTargetLocked->empty() or
				$eMarketDeviceTargetLocked->is($eMarketDevice) or
				$eMarketDeviceTargetLocked->acceptSharing() === FALSE
			) {
				MarketDeviceDraft::model()->commit();
				MarketDeviceDraft::fail('target.check', [$eMarketDeviceTarget]);
				return new MarketDeviceDraft();
			}

			if($eMarketDeviceTargetLocked->isSilent()) {
				MarketDeviceDraft::model()->commit();
				$eMarketDeviceTarget['signaledAt'] = $eMarketDeviceTargetLocked['signaledAt'];
				MarketDeviceDraft::fail('target.stale', [$eMarketDeviceTarget]);
				return new MarketDeviceDraft();
			}

			// L'envoi au TPE se lit sous le verrou du poste, que son envoi prend aussi (MarketDeviceLib::writeReturn())
			if(\payment\TerminalLib::getSentAtByMarketDevice($eMarketDevice, forUpdate: TRUE) !== NULL) {
				MarketDeviceDraft::model()->commit();
				MarketDeviceDraft::fail('transfer.charging');
				return new MarketDeviceDraft();
			}

			$eMarketDeviceDraftLocked = MarketDeviceDraft::model()
				->select(['id', 'revision', 'transferredFrom'])
				->whereMarketDevice($eMarketDevice)
				->whereDraft($eMarketDeviceDraftBuilt['draft'])
				->option('for-update')
				->get();

			if(
				$eMarketDeviceDraftLocked->notEmpty() and
				$eMarketDeviceDraftLocked['revision'] > $eMarketDeviceDraftBuilt['revision']
			) {
				MarketDeviceDraft::model()->commit();
				MarketDeviceDraft::fail('transfer.changed');
				return new MarketDeviceDraft();
			}

			$eMarketDeviceDraft = $eMarketDeviceDraftBuilt;
			$eMarketDeviceDraft['transferredDraft'] = $eMarketDeviceDraft['draft'];
			$eMarketDeviceDraft['marketDevice'] = $eMarketDeviceTargetLocked;
			$eMarketDeviceDraft['draft'] = NULL;
			$eMarketDeviceDraft['status'] = MarketDeviceDraft::TRANSFERRED;
			$eMarketDeviceDraft['transferredFrom'] = $eMarketDevice;
			$eMarketDeviceDraft['transferredAt'] = MarketDeviceDraft::model()->now();

			// Une vente reçue d'un troisième poste garde sa ligne, et la pierre tombale qu'elle porte pour lui : la
			// vente part sur une ligne neuve
			if($eMarketDeviceDraftLocked->notEmpty()) {

				if($eMarketDeviceDraftLocked['transferredFrom']->notEmpty()) {

					self::close($eMarketDevice, $eMarketDeviceDraftLocked);
					self::create($eMarketDeviceDraft);

				} else {

					$eMarketDeviceDraft['id'] = $eMarketDeviceDraftLocked['id'];

					self::update($eMarketDeviceDraft, [...self::getPropertiesShare(), 'marketDevice', 'status', 'transferredFrom', 'transferredDraft', 'transferredAt']);

				}

			} else {
				self::create($eMarketDeviceDraft);
			}

			MarketDeviceDraft::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceDraft::model()->rollBack();

			throw $exception;

		}

		return $eMarketDeviceDraft;

	}

	/**
	 * Le poste `$eMarketDevice` prend la vente en cours `$e` à un poste du même marché qui se tait
	 * (MarketDeviceDraft::acceptPull()) : le transfert part de l'appareil qui reçoit, quand celui qui tient la vente ne
	 * peut plus la donner. `$e` ne porte que l'id de la ligne et la révision que l'écran a lue, aucun contenu ne vient
	 * de l'appareil. La vente arrive comme une vente transférée, que le poste prend à son partage suivant, et la pierre
	 * tombale désigne le poste qui la tenait : son appareil efface sa copie à son retour (share(), `taken`).
	 *
	 * Les verrous se prennent dans l'ordre de transfer(), les deux postes par id croissant, l'envoi au TPE, puis la
	 * ligne, et tout se juge sur ce qu'ils tiennent. La ligne garde son id, que la vente reçue désigne (`transfer`) :
	 * la même demande renvoyée la trouve au poste et la rend sans rien écrire. Un refus est posé en fail et rend une
	 * vente vide.
	 *
	 * `$closing` dit que la demande vient du panneau de clôture, où la vente se prend aussi à un poste qui répond
	 * (MarketDeviceDraft::acceptPullClosing()) : tous les autres refus tiennent.
	 */
	public static function pull(MarketDevice $eMarketDevice, MarketDeviceDraft $e, bool $closing = FALSE): MarketDeviceDraft {

		$eMarketDevice->expects(['id', 'structure', 'market']);
		$e->expects(['id', 'revision']);

		$eMarketDeviceDraftRead = MarketDeviceDraft::model()
			->select([
				'id',
				'marketDevice' => ['structure', 'market']
			])
			->whereStructure($eMarketDevice['structure'])
			->whereMarket($eMarketDevice['market'])
			->whereId($e['id'])
			->get();

		if($eMarketDeviceDraftRead->empty()) {
			MarketDeviceDraft::fail('pull.gone');
			return new MarketDeviceDraft();
		}

		$eMarketDeviceHolder = $eMarketDeviceDraftRead['marketDevice'];

		MarketDeviceDraft::model()->beginTransaction();

		try {

			$cMarketDeviceLocked = self::lockMarketDevices(new \Collection([
				$eMarketDevice['id'] => $eMarketDevice,
				$eMarketDeviceHolder['id'] => $eMarketDeviceHolder,
			]));

			$eMarketDeviceLocked = $cMarketDeviceLocked[$eMarketDevice['id']] ?? new MarketDevice();

			if(
				$eMarketDeviceLocked->empty() or
				$eMarketDeviceLocked->acceptSharing() === FALSE
			) {
				MarketDeviceDraft::model()->commit();
				MarketDevice::fail('service.required');
				return new MarketDeviceDraft();
			}

			// L'envoi au TPE se lit sous le verrou du poste, que son envoi prend aussi (MarketDeviceLib::writeReturn())
			$sentAt = \payment\TerminalLib::getSentAtByMarketDevice($eMarketDeviceHolder, forUpdate: TRUE);

			$eMarketDeviceDraft = MarketDeviceDraft::model()
				->select([
					'id', 'structure', 'market', 'marketDevice', 'draft', 'revision', 'status', 'startedAt', 'total', 'content',
					'transferredFrom', 'transferredDraft', 'transferredAt',
					// Les groupes du client donnent la grille de prix que le poste calcule pour la vente tirée
					'customer' => ['name', 'email', 'groups'],
				])
				->whereStructure($eMarketDevice['structure'])
				->whereMarket($eMarketDevice['market'])
				->whereId($e['id'])
				->option('for-update')
				->get();

			$refusal = self::getPullRefusal($eMarketDevice, $cMarketDeviceLocked[$eMarketDeviceHolder['id']] ?? new MarketDevice(), $eMarketDeviceDraft, $e['revision'], $sentAt, $closing);

			if(
				$refusal !== NULL or
				$eMarketDeviceDraft['marketDevice']->is($eMarketDevice)
			) {

				MarketDeviceDraft::model()->commit();

				if($refusal !== NULL) {
					MarketDeviceDraft::fail($refusal);
					return new MarketDeviceDraft();
				}

				return $eMarketDeviceDraft;

			}

			$eMarketDeviceDraft['marketDevice'] = $eMarketDevice;

			if($eMarketDeviceDraft->isTransferred()) {

				// Une vente en route vers le poste muet n'est sur aucun appareil : elle change de destinataire, et sa pierre
				// tombale reste celle du poste qui l'a donnée
				self::update($eMarketDeviceDraft, ['marketDevice']);

			} else {

				// La ligne ne porte qu'une pierre tombale, désormais celle du poste muet : celle qu'elle portait pour un
				// troisième poste passe sur une ligne neuve, sans `draft`, que plus aucune liste ne lit. Celle du poste
				// muet lui-même, qui avait donné la vente puis l'avait reprise, est remplacée : recopiée à son poste, elle
				// se lirait comme une vente enregistrée à la clôture (getSilentByMarket())
				if(
					$eMarketDeviceDraft['transferredFrom']->notEmpty() and
					$eMarketDeviceDraft['transferredFrom']->is($eMarketDeviceHolder) === FALSE
				) {

					self::create(new MarketDeviceDraft([
						'marketDevice' => $eMarketDeviceHolder,
						'draft' => NULL,
						'status' => MarketDeviceDraft::OPEN,
					] + $eMarketDeviceDraft->extracts(['structure', 'market', 'revision', 'startedAt', 'customer', 'total', 'content', 'transferredFrom', 'transferredDraft', 'transferredAt'])));

				}

				$eMarketDeviceDraft->merge([
					'transferredFrom' => $eMarketDeviceHolder,
					'transferredDraft' => $eMarketDeviceDraft['draft'],
					'transferredAt' => MarketDeviceDraft::model()->now(),
					'draft' => NULL,
					'status' => MarketDeviceDraft::TRANSFERRED,
				]);

				self::update($eMarketDeviceDraft, ['marketDevice', 'draft', 'status', 'transferredFrom', 'transferredDraft', 'transferredAt']);

			}

			MarketDeviceDraft::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceDraft::model()->rollBack();

			throw $exception;

		}

		return $eMarketDeviceDraft;

	}

	/**
	 * Ce qui refuse au poste `$eMarketDevice` la vente `$eMarketDeviceDraft`, relue sous verrou avec le poste
	 * `$eMarketDeviceHolder` qui la tenait à la première lecture, NULL quand rien ne s'y oppose. Une vente déjà au poste
	 * qui la demande n'est pas refusée tant qu'elle y vit, reçue ou prise : seule sa pierre tombale l'est.
	 */
	private static function getPullRefusal(MarketDevice $eMarketDevice, MarketDevice $eMarketDeviceHolder, MarketDeviceDraft $eMarketDeviceDraft, ?int $revision, ?string $sentAt, bool $closing): ?string {

		if($eMarketDeviceDraft->empty()) {
			return 'pull.gone';
		}

		if($eMarketDeviceDraft['marketDevice']->is($eMarketDevice)) {

			return (
				$eMarketDeviceDraft->isTransferred() or
				$eMarketDeviceDraft['draft'] !== NULL
			) ? NULL : 'pull.gone';

		}

		// Un autre poste l'a prise entre les deux lectures : celui qui la tient maintenant n'est pas verrouillé
		if(
			$eMarketDeviceHolder->empty() or
			$eMarketDeviceDraft['marketDevice']->is($eMarketDeviceHolder) === FALSE
		) {
			return 'pull.gone';
		}

		$eMarketDeviceDraft['marketDevice'] = $eMarketDeviceHolder;

		if($eMarketDeviceDraft->isHeld() === FALSE) {
			return (MarketDeviceLib::getCheckoutPositions($eMarketDeviceDraft['content']) !== []) ? 'pull.card' : 'pull.gone';
		}

		if($eMarketDeviceDraft['revision'] !== $revision) {
			return 'pull.changed';
		}

		if(($closing ? $eMarketDeviceDraft->acceptPullClosing() : $eMarketDeviceDraft->acceptPull()) === FALSE) {
			return $eMarketDeviceHolder->acceptSharing() ? 'pull.reachable' : 'pull.gone';
		}

		// Une carte qui attend sur le TPE du poste qui tient la vente peut être celle de cette vente
		if($sentAt !== NULL) {
			return 'pull.card';
		}

		return NULL;

	}

	/**
	 * Le poste de caisse auquel un vendeur transfère une vente, parmi ceux du marché, nommé par son vendeur pour les
	 * refus. Son état se juge sous verrou, dans transfer().
	 */
	public static function getTarget(Sale $eSaleMarket, ?int $id): MarketDevice {

		$eSaleMarket->expects(['structure']);

		return MarketDevice::model()
			->select([
				'id', 'structure', 'market', 'createdAt', 'signaledAt',
				'user' => ['firstName', 'lastName']
			])
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereId($id)
			->get();

	}

	/**
	 * Les postes de caisse auxquels `$eMarketDevice` peut transférer une vente : les autres postes du marché qui
	 * partagent encore (MarketDevice::acceptSharing()), du plus ancien au plus récent. Chacun porte `stale`, qui le
	 * grise dans le menu.
	 */
	public static function getTargets(Sale $eSaleMarket, MarketDevice $eMarketDevice): \Collection {

		$eSaleMarket->expects(['structure']);

		$cMarketDevice = MarketDevice::model()
			->select([
				'id', 'createdAt', 'signaledAt',
				'user' => ['firstName', 'lastName', 'vignette', 'status']
			])
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->whereClosedAt(NULL)
			->whereLostAt(NULL)
			->whereId('!=', $eMarketDevice['id'])
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		foreach($cMarketDevice as $eMarketDeviceTarget) {
			$eMarketDeviceTarget['stale'] = $eMarketDeviceTarget->isSilent();
		}

		return $cMarketDevice;

	}

	/**
	 * Une vente reçue par transfert, dans la forme où l'appareil garde une vente en cours
	 * (SellingMarketDeviceDraft.copy()), en entiers : l'appareil la crée sous un id à lui, et `transfer` désigne la ligne
	 * qu'il prendra à son partage suivant. Le nom du client voyage avec elle, comme l'appareil le garde pour le montrer
	 * sans réseau, et `customerEmail` dit si sa fiche porte une adresse, sans la donner (route `grid`).
	 */
	public static function getDeviceDraft(MarketDeviceDraft $e): array {

		$e->expects(['id', 'revision', 'startedAt', 'total', 'content', 'customer']);

		return [
			'transfer' => $e['id'],
			'revision' => $e['revision'],
			'createdAt' => $e['startedAt'],
			'customer' => $e['customer']->empty() ? NULL : $e['customer']['id'],
			'customerName' => $e['customer']->empty() ? NULL : $e['customer']['name'],
			'customerEmail' => ($e['customer']->notEmpty() and $e['customer']['email'] !== NULL),
			'total' => (int)round($e['total'] * 100),
			'discountPercent' => $e['content']['discountPercent'],
			'discountValue' => $e['content']['discountValue'],
			'round' => $e['content']['round'],
			'items' => $e['content']['items'],
			'payments' => $e['content']['payments'],
		];

	}

	/**
	 * La vente en cours `$draft` du poste, payée ou annulée sur l'appareil, dont le serveur vient de recevoir la vente
	 * (MarketDeviceLib::receive()) : elle quitte la liste sans attendre le partage suivant du poste. L'appelant tient le
	 * verrou du poste, que le partage prend aussi avant ses ventes en cours. Une vente transférée et pas encore prise n'a
	 * pas d'id sur ce poste, et n'est jamais désignée.
	 */
	public static function closeSold(MarketDevice $eMarketDevice, int $draft): void {

		$eMarketDeviceDraft = MarketDeviceDraft::model()
			->select(['id', 'transferredFrom'])
			->whereMarketDevice($eMarketDevice)
			->whereDraft($draft)
			->whereStatus(MarketDeviceDraft::OPEN)
			->option('for-update')
			->get();

		if($eMarketDeviceDraft->notEmpty()) {
			self::close($eMarketDevice, $eMarketDeviceDraft);
		}

	}

	/**
	 * Une vente en cours qui quitte la liste de son poste `$eMarketDevice` : effacée, sauf quand sa ligne porte la pierre
	 * tombale d'un transfert, qui reste sans `draft` (voir la classe). La pierre tombale du poste lui-même, celle d'une
	 * vente qu'il a donnée puis reprise, s'efface avec elle : restée sans `draft`, elle se lirait comme une vente
	 * enregistrée à la clôture (closeRecorded()).
	 */
	private static function close(MarketDevice $eMarketDevice, MarketDeviceDraft $e): void {

		$e->expects(['id', 'transferredFrom']);

		if(
			$e['transferredFrom']->empty() or
			$e['transferredFrom']->is($eMarketDevice)
		) {
			self::delete($e);
			return;
		}

		$e['draft'] = NULL;

		self::update($e, ['draft']);

	}

	/**
	 * Les postes de caisse, verrouillés dans l'ordre de leur id : deux transferts croisés entre les mêmes postes les
	 * prennent dans le même ordre, et ne s'interbloquent pas. Un poste d'un autre marché manque à la collection rendue.
	 */
	private static function lockMarketDevices(\Collection $cMarketDevice): \Collection {

		$eMarketDevice = $cMarketDevice->first();

		return MarketDevice::model()
			->select(['id', 'status', 'closedAt', 'lostAt', 'signaledAt'])
			->whereStructure($eMarketDevice['structure'])
			->whereMarket($eMarketDevice['market'])
			->whereId('IN', $cMarketDevice->getIds())
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(index: 'id');

	}

	/** Une liste de ventes en cours, chacune désignée par son id local, sans doublon, sous le plafond du poste. */
	private static function acceptDrafts(mixed $drafts): bool {

		if(
			is_array($drafts) === FALSE or
			array_is_list($drafts) === FALSE or
			count($drafts) > SellingSetting::MARKET_DEVICE_DRAFTS
		) {
			return FALSE;
		}

		foreach($drafts as $draft) {

			if(
				is_array($draft) === FALSE or
				is_int($draft['id'] ?? NULL) === FALSE or
				is_int($draft['revision'] ?? NULL) === FALSE or
				is_int($draft['total'] ?? NULL) === FALSE or
				is_array($draft['items'] ?? NULL) === FALSE or
				(($draft['customer'] ?? NULL) !== NULL and is_int($draft['customer']) === FALSE) or
				(($draft['transfer'] ?? NULL) !== NULL and is_int($draft['transfer']) === FALSE)
			) {
				return FALSE;
			}

		}

		return (count(array_unique(array_column($drafts, 'id'))) === count($drafts));

	}

	/**
	 * La vente en cours d'un poste, construite par build() depuis ce que l'appareil envoie, en entiers comme
	 * l'appareil la garde. Un refus est posé en fail et rend une vente vide.
	 */
	private static function build(MarketDevice $eMarketDevice, array $draft): MarketDeviceDraft {

		$e = new MarketDeviceDraft([
			'structure' => $eMarketDevice['structure'],
			'market' => $eMarketDevice['market'],
			'marketDevice' => $eMarketDevice,
			'status' => MarketDeviceDraft::OPEN,
			'transferredFrom' => new MarketDevice(),
			'transferredDraft' => NULL,
			'transferredAt' => NULL,
		]);

		$fw = new \FailWatch();

		$e->build(self::getPropertiesShare(), [
			'draft' => $draft['id'],
			'revision' => $draft['revision'],
			'startedAt' => $draft['createdAt'] ?? NULL,
			'customer' => $draft['customer'] ?? NULL,
			'total' => $draft['total'] / 100,
			'content' => $draft,
		]);

		return $fw->ok() ? $e : new MarketDeviceDraft();

	}

	/**
	 * Efface les ventes en cours d'un poste qui se ferme, se perd ou dont le marché se clôt, et les pierres tombales
	 * qu'il a laissées chez les autres. Une vente qu'il a transférée et qui vit chez un autre poste ne garde plus sa
	 * trace : il ne partagera plus rien. Une vente qu'on lui a transférée et qu'il n'a pas encore prise revient au
	 * poste de caisse qui la lui a donnée, s'il partage encore (MarketDevice::acceptSharing()) : elle y arrive comme une
	 * vente reçue, à son partage suivant. Sa pierre tombale reste, pour qu'un donneur qui n'a pas lu la réponse du
	 * transfert efface sa copie plutôt que de la partager une seconde fois. Un donneur qui se ferme en même temps
	 * l'efface à sa propre fermeture : la clôture du marché pose la sienne sur chaque poste avant de le purger
	 * (MarketDeviceLib::close()), et une ligne qui lui reviendrait après n'est plus lue par aucune liste.
	 */
	public static function deleteByMarketDevice(MarketDevice $eMarketDevice): void {

		$cMarketDeviceDraft = MarketDeviceDraft::model()
			->select([
				'id', 'marketDevice', 'draft', 'status',
				'transferredFrom' => ['status', 'closedAt', 'lostAt']
			])
			->or(
				fn() => $this->whereMarketDevice($eMarketDevice),
				fn() => $this->whereTransferredFrom($eMarketDevice)
			)
			->getCollection();

		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {

			if($eMarketDeviceDraft['marketDevice']->is($eMarketDevice)) {

				$eMarketDeviceGiver = $eMarketDeviceDraft['transferredFrom'];

				if(
					$eMarketDeviceDraft->isTransferred() and
					$eMarketDeviceGiver->notEmpty() and
					$eMarketDeviceGiver->acceptSharing()
				) {

					$eMarketDeviceDraft['marketDevice'] = $eMarketDeviceGiver;

					self::update($eMarketDeviceDraft, ['marketDevice']);

				} else {
					self::delete($eMarketDeviceDraft);
				}

			} else if(
				$eMarketDeviceDraft['status'] === MarketDeviceDraft::OPEN and
				$eMarketDeviceDraft['draft'] === NULL
			) {

				self::delete($eMarketDeviceDraft);

			} else {

				$eMarketDeviceDraft['transferredFrom'] = new MarketDevice();
				$eMarketDeviceDraft['transferredDraft'] = NULL;

				self::update($eMarketDeviceDraft, ['transferredFrom', 'transferredDraft']);

			}

		}

	}

	/**
	 * Le client d'une vente en cours suit la fusion de sa fiche (CustomerMergeLib::merge()). L'écriture est de masse,
	 * dans la transaction de la fusion : elle ne lit rien, ne juge rien et ne peut donc pas la faire échouer. La
	 * colonne n'a pas d'index : la table ne garde que les ventes en cours des postes de caisse ouverts, au plus
	 * MARKET_DEVICE_DRAFTS par poste, effacées à leur fermeture, et une fusion est un geste rare.
	 */
	public static function updateCustomer(Customer $eCustomerFrom, Customer $eCustomerTo): void {

		MarketDeviceDraft::model()
			->whereCustomer($eCustomerFrom)
			->update([
				'customer' => $eCustomerTo,
				'updatedAt' => MarketDeviceDraft::model()->now()
			]);

	}

	/** Ce qu'une ligne de la liste montre d'une vente en cours, de son poste et de son vendeur. */
	private static function getSelectionList(): array {

		return [
			'id', 'structure', 'draft', 'revision', 'status', 'startedAt', 'total',
			'marketDevice' => [
				'status', 'closedAt', 'lostAt', 'createdAt', 'signaledAt',
				'user' => ['firstName', 'lastName', 'vignette', 'status']
			],
			'customer' => ['name'],
		];

	}

	/**
	 * Les ventes en cours que les postes de caisse ouverts du marché partagent, les plus récentes d'abord comme la
	 * liste des ventes : celles qu'ils tiennent, et celles qui partent à l'un d'eux par transfert. Chacune porte
	 * `stale`, vrai quand son poste se tait (MarketDevice::isSilent()).
	 */
	public static function getSharedByMarket(Sale $eSaleMarket): \Collection {

		$eSaleMarket->expects(['structure']);

		$cMarketDeviceDraft = self::whereShared(MarketDeviceDraft::model(), $eSaleMarket)
			->select(self::getSelectionList())
			->sort(['startedAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(index: 'id');

		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {
			$eMarketDeviceDraft['stale'] = $eMarketDeviceDraft['marketDevice']->isSilent();
		}

		return $cMarketDeviceDraft;

	}

	/**
	 * Les ventes en cours du marché et celles que les postes de caisse partagent, mêlées dans l'ordre de la liste, les
	 * plus récentes d'abord : l'appareil y range ensuite les siennes à leur heure (data-market-device-at).
	 */
	public static function getListed(Sale $eSaleMarket, \Collection $ccSale): array {

		$eSaleMarket->expects(['cMarketDeviceDraftShared']);

		$cSaleDraft = $ccSale->empty() ? new \Collection() : $ccSale[Sale::DRAFT];

		$listed = [];

		foreach($cSaleDraft as $eSale) {
			$listed[] = $eSale;
		}

		foreach($eSaleMarket['cMarketDeviceDraftShared'] as $eMarketDeviceDraft) {
			$listed[] = $eMarketDeviceDraft;
		}

		usort($listed, fn(Sale|MarketDeviceDraft $e1, Sale|MarketDeviceDraft $e2) => strcmp(
			$e2 instanceof Sale ? $e2['createdAt'] : $e2['startedAt'],
			$e1 instanceof Sale ? $e1['createdAt'] : $e1['startedAt']
		));

		return $listed;

	}

	/**
	 * Ce qui dit qu'une liste a changé, par vente en cours partagée : son poste, sa révision et le silence de son
	 * poste. Un écran le compare à ses lignes, et relit la liste quand il diffère. Celles du poste `$eMarketDeviceExcept`
	 * n'y sont pas : l'appareil qui les tient les dessine lui-même.
	 */
	public static function getSignature(\Collection $cMarketDeviceDraft, MarketDevice $eMarketDeviceExcept = new MarketDevice()): array {

		$signature = [];

		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {

			if($eMarketDeviceDraft['marketDevice']->is($eMarketDeviceExcept)) {
				continue;
			}

			$signature[] = [$eMarketDeviceDraft['id'], $eMarketDeviceDraft['marketDevice']['id'], $eMarketDeviceDraft['revision'], $eMarketDeviceDraft['stale']];

		}

		return $signature;

	}

	/** Une vente en cours partagée sur le marché, lue entière, vide quand elle n'y est plus. */
	public static function getSharedById(Sale $eSaleMarket, ?int $id): MarketDeviceDraft {

		$eSaleMarket->expects(['structure']);

		$eMarketDeviceDraft = self::whereShared(MarketDeviceDraft::model(), $eSaleMarket)
			// getSale() pose la TVA de la vente d'après le régime de son client
			->select([...self::getSelectionList(), 'content', 'customer' => ['name', 'vatApplication']])
			->whereId($id)
			->get();

		if($eMarketDeviceDraft->notEmpty()) {
			$eMarketDeviceDraft['stale'] = $eMarketDeviceDraft['marketDevice']->isSilent();
		}

		return $eMarketDeviceDraft;

	}

	private static function whereShared(MarketDeviceDraftModel $mMarketDeviceDraft, Sale $eSaleMarket): MarketDeviceDraftModel {

		$mMarketDevice = new MarketDeviceModel()
			->select(['id'])
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->whereClosedAt(NULL)
			->whereLostAt(NULL);

		return $mMarketDeviceDraft
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereMarketDevice('IN', $mMarketDevice->getSql())
			->or(
				fn() => $this->whereDraft('!=', NULL),
				fn() => $this->whereStatus(MarketDeviceDraft::TRANSFERRED)
			);

	}

	/**
	 * Les ventes transférées au poste qu'il n'a pas encore prises, avec ce que l'appareil garde d'une vente en cours :
	 * le nom du client, que l'appareil montre sans réseau, si sa fiche porte une adresse, ses groupes, dont la grille de
	 * prix se calcule pour la vente reprise, et le vendeur qui l'a donnée.
	 */
	private static function getReceivedByMarketDevice(MarketDevice $eMarketDevice): \Collection {

		return MarketDeviceDraft::model()
			->select([
				'id', 'marketDevice', 'revision', 'startedAt', 'total', 'content',
				'customer' => ['name', 'email', 'groups'],
				'transferredFrom' => [
					'user' => ['firstName', 'lastName', 'status']
				],
			])
			->whereMarketDevice($eMarketDevice)
			->whereStatus(MarketDeviceDraft::TRANSFERRED)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * La vente en cours lue sur un autre écran, comme la page d'une vente la montre : une vente de caisse construite
	 * sans écriture, et ses lignes, recopiées des articles du marché qu'elles désignent. Un article retiré du marché
	 * depuis manque aux lignes.
	 *
	 * @return array{eSale: Sale, cItem: \Collection}
	 */
	public static function getSale(Sale $eSaleMarket, MarketDeviceDraft $eMarketDeviceDraft): array {

		$eSaleMarket->expects(['structure', 'deliveredAt']);
		$eMarketDeviceDraft->expects(['content', 'startedAt', 'customer', 'total']);

		$content = $eMarketDeviceDraft['content'];

		$eSale = new Sale([
			'id' => NULL,
			'structure' => $eSaleMarket['structure'],
			'customer' => $eMarketDeviceDraft['customer'],
			'profile' => Sale::SALE_MARKET,
			'type' => Customer::PRIVATE,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => $eSaleMarket['deliveredAt'],
			'marketParent' => $eSaleMarket,
			'imported' => FALSE,
			'discountPercent' => $content['discountPercent'],
			'discountValue' => $content['discountValue'] / 100,
			'priceIncludingVat' => $eMarketDeviceDraft['total'],
			'createdAt' => $eMarketDeviceDraft['startedAt'],
		]);

		$eSale['taxes'] = $eSale->getTaxesFromType();

		SaleLib::fillVat($eSale);

		$cItemMarket = ItemLib::getBySale($eSaleMarket, index: 'id');

		$cItem = new \Collection();

		foreach($content['items'] as $item) {

			if($cItemMarket->offsetExists($item['parent']) === FALSE) {
				continue;
			}

			$eItem = new Item($cItemMarket[$item['parent']]->getArrayCopy());
			$eItem->merge([
				'id' => NULL,
				'sale' => $eSale,
				'subscription' => new \amap\Subscription(),
				'locked' => $item['locked'],
				'number' => $item['number'] / 10000,
				'unitPrice' => $item['unitPrice'] / 10000,
				'unitPriceInitial' => ($item['unitPriceInitial'] === NULL) ? NULL : $item['unitPriceInitial'] / 10000,
				'price' => $item['price'] / 100,
				'packaging' => ($item['packaging'] === NULL) ? NULL : $item['packaging'] / 10000,
			]);

			$cItem[] = $eItem;

		}

		// Les ingrédients de l'article du marché suivent ses quantités à lui, pas celles de cette vente
		ItemLib::fillIngredientsFromComposition($cItem);

		return [
			'eSale' => $eSale,
			'cItem' => $cItem,
		];

	}

	/**
	 * Les ventes en cours des postes de caisse ouverts du marché qui se taisent (MarketDevice::isSilent()), que le
	 * panneau de clôture propose d'enregistrer, et celles qu'il a déjà enregistrées, dont la pierre tombale désigne
	 * leur propre poste (voir la classe) : celles-ci portent `recorded`. `articles` compte les lignes de chacune. Les plus
	 * anciennes d'abord. Un poste qui partage encore les termine lui-même, et l'enregistrement en ferait deux maitres
	 * pour la même vente.
	 */
	public static function getSilentByMarket(Sale $eSaleMarket): \Collection {

		$eSaleMarket->expects(['structure']);

		$mMarketDevice = new MarketDeviceModel()
			->select(['id'])
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->whereClosedAt(NULL)
			->whereLostAt(NULL);

		$cMarketDeviceDraft = MarketDeviceDraft::model()
			->select([
				'id', 'structure', 'market', 'draft', 'revision', 'status', 'startedAt', 'total', 'content', 'transferredFrom', 'transferredDraft',
				'marketDevice' => [
					'structure', 'market', 'status', 'closedAt', 'lostAt', 'createdAt', 'signaledAt',
					'user' => ['firstName', 'lastName', 'vignette', 'status']
				],
				'customer' => ['name'],
			])
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereMarketDevice('IN', $mMarketDevice->getSql())
			->whereStatus(MarketDeviceDraft::OPEN)
			->or(
				fn() => $this->whereDraft('!=', NULL),
				fn() => $this
					->whereDraft(NULL)
					->where('m1.transferredFrom = m1.marketDevice')
			)
			->sort(['startedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id')
			->find(fn(MarketDeviceDraft $e) => $e['marketDevice']->isSilent());

		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {
			$eMarketDeviceDraft['recorded'] = ($eMarketDeviceDraft['draft'] === NULL);
			$eMarketDeviceDraft['articles'] = count($eMarketDeviceDraft['content']['items']);
		}

		return $cMarketDeviceDraft;

	}

	/**
	 * Les ventes en cours du marché qui retiennent sa clôture (MarketDeviceDraft::isHeld()), sur les postes de caisse
	 * qui partagent encore, muets ou non, les plus anciennes d'abord. Chacune porte `stale`, vrai quand son poste se
	 * tait, et `articles`, le nombre de ses lignes. Avec `$lock`, l'appelant tient déjà le verrou des postes, que le
	 * partage et le transfert prennent avant les lignes.
	 */
	public static function getHeldByMarket(Sale $eSaleMarket, bool $lock = FALSE): \Collection {

		$eSaleMarket->expects(['structure']);

		$mMarketDeviceDraft = self::whereShared(MarketDeviceDraft::model(), $eSaleMarket);

		if($lock) {
			$mMarketDeviceDraft->option('for-update');
		}

		$cMarketDeviceDraft = $mMarketDeviceDraft
			->select([
				'id', 'structure', 'market', 'draft', 'revision', 'status', 'startedAt', 'total', 'content', 'transferredFrom', 'transferredDraft',
				'marketDevice' => [
					'structure', 'market', 'status', 'closedAt', 'lostAt', 'createdAt', 'signaledAt',
					'user' => ['firstName', 'lastName', 'vignette', 'status']
				],
				'customer' => ['name'],
			])
			->sort(['startedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id')
			->find(fn(MarketDeviceDraft $e) => $e->isHeld());

		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {
			$eMarketDeviceDraft['stale'] = $eMarketDeviceDraft['marketDevice']->isSilent();
			$eMarketDeviceDraft['articles'] = count($eMarketDeviceDraft['content']['items']);
		}

		return $cMarketDeviceDraft;

	}

	/**
	 * Les ventes en cours que le poste retient (MarketDeviceDraft::isHeld()), lues dans la transaction qui le ferme,
	 * sous son verrou.
	 */
	public static function getHeldByMarketDevice(MarketDevice $eMarketDevice): \Collection {

		$eMarketDevice->expects(['structure']);

		return MarketDeviceDraft::model()
			->select(['id', 'draft', 'status', 'startedAt', 'total', 'content', 'marketDevice'])
			->whereStructure($eMarketDevice['structure'])
			->whereMarketDevice($eMarketDevice)
			->option('for-update')
			->getCollection(index: 'id')
			->find(fn(MarketDeviceDraft $e) => $e->isHeld());

	}

	/**
	 * Les ventes en cours que le poste porte encore, lues dans la transaction qui enregistre l'une d'elles, sous le
	 * verrou du poste : le rapprochement de ses cartes s'y rejoue (applyCheckouts()).
	 */
	public static function getOpenByMarketDevice(MarketDevice $eMarketDevice): \Collection {

		$eMarketDevice->expects(['structure']);

		return MarketDeviceDraft::model()
			->select(['id', 'draft', 'startedAt', 'total', 'content', 'marketDevice'])
			->whereStructure($eMarketDevice['structure'])
			->whereMarketDevice($eMarketDevice)
			->whereStatus(MarketDeviceDraft::OPEN)
			->whereDraft('!=', NULL)
			->getCollection(index: 'id');

	}

	/**
	 * Rapproche chaque vente en cours de `$cMarketDeviceDraft` des cartes que son poste a encaissées et que rien ne
	 * compte (`\payment\TerminalLib::getCardsFree()`), sans rien écrire. Une vente est payée (`paid`) quand
	 * tous ses règlements sont des cartes SumUp, que leur somme fait son total, et que chaque carte désigne un seul
	 * envoi : celui que la tablette a noté sur le règlement (`checkout`), ou à défaut le seul envoi libre de son poste
	 * au même montant, passé depuis qu'elle a été commencée. Un envoi qui pourrait payer deux règlements, de la même
	 * vente ou de deux ventes, n'en paie aucun : au moindre doute, rien ne se propose, et la carte va aux cartes à
	 * vérifier après la clôture. `checkouts` donne l'envoi de chaque règlement d'une vente payée, `paidAt` l'heure du
	 * dernier.
	 */
	public static function applyCheckouts(Sale $eSaleMarket, \Collection $cMarketDeviceDraft): void {

		$eSaleMarket->expects(['structure']);

		$cMarketDeviceDraftOpen = $cMarketDeviceDraft->find(fn(MarketDeviceDraft $e) => $e['draft'] !== NULL);

		$methods = [];
		$devices = [];

		foreach($cMarketDeviceDraftOpen as $eMarketDeviceDraft) {
			$methods = array_merge($methods, array_column($eMarketDeviceDraft['content']['payments'], 'method'));
			$devices[$eMarketDeviceDraft['marketDevice']['id']] = $eMarketDeviceDraft['marketDevice'];
		}

		$cMethod = ($methods === []) ? new \Collection() : \payment\Method::model()
			->select(['id', 'fqn'])
			->whereStructure($eSaleMarket['structure'])
			->whereId('IN', array_unique($methods))
			->getCollection(index: 'id');

		$cards = \payment\TerminalLib::getCardsFree($eSaleMarket, new \Collection($devices));

		$candidates = [];
		$uses = [];

		foreach($cMarketDeviceDraftOpen as $id => $eMarketDeviceDraft) {

			$payments = $eMarketDeviceDraft['content']['payments'];

			if(
				$payments === [] or
				array_sum(array_column($payments, 'amount')) !== (int)round($eMarketDeviceDraft['total'] * 100) or
				array_filter($payments, fn(array $payment): bool => ($cMethod[$payment['method']]['fqn'] ?? NULL) !== \payment\MethodLib::SUMUP_CARD) !== []
			) {
				continue;
			}

			foreach($payments as $position => $payment) {

				$candidates[$id][$position] = array_keys(array_filter($cards, fn(array $card): bool => (
					$card['marketDevice']->is($eMarketDeviceDraft['marketDevice']) and
					(int)round($card['amount'] * 100) === $payment['amount'] and
					(array_key_exists('checkout', $payment) ? $card['id'] === $payment['checkout'] : $card['createdAt'] >= $eMarketDeviceDraft['startedAt'])
				)));

				foreach($candidates[$id][$position] as $checkout) {
					$uses[$checkout] = ($uses[$checkout] ?? 0) + 1;
				}

			}

		}

		foreach($cMarketDeviceDraft as $id => $eMarketDeviceDraft) {

			$checkouts = [];

			foreach($candidates[$id] ?? [] as $position => $checkoutsCandidate) {

				if(
					count($checkoutsCandidate) === 1 and
					$uses[$checkoutsCandidate[0]] === 1
				) {
					$checkouts[$position] = $checkoutsCandidate[0];
				}

			}

			$paid = (
				$checkouts !== [] and
				count($checkouts) === count($eMarketDeviceDraft['content']['payments'])
			);

			$eMarketDeviceDraft['paid'] = $paid;
			$eMarketDeviceDraft['checkouts'] = $paid ? $checkouts : [];
			$eMarketDeviceDraft['paidAt'] = $paid ? max(array_map(fn(int $checkout): string => $cards[$checkout]['createdAt'], $checkouts)) : NULL;

		}

	}

	/**
	 * Verrouille, dans la transaction qui enregistre la vente en cours `$e` depuis le panneau de clôture, son poste
	 * puis sa ligne, et rejuge ce que le panneau a montré : le poste ouvert, toujours silencieux, sans montant qui
	 * attende le TPE, et la vente toujours là à la révision que le gérant a vue. Le partage prend le même poste avant
	 * ses lignes : une tablette qui revient attend l'enregistrement, ou le fait refuser. Rend le refus, NULL sinon,
	 * et pose sur `$e` la ligne verrouillée.
	 */
	public static function lockForRecording(MarketDevice $eMarketDevice, MarketDeviceDraft $e): ?string {

		$e->expects(['id', 'revision']);

		$eMarketDeviceLocked = self::lockMarketDevices(new \Collection([$eMarketDevice['id'] => $eMarketDevice]))[$eMarketDevice['id']] ?? new MarketDevice();

		if(
			$eMarketDeviceLocked->empty() or
			$eMarketDeviceLocked->acceptSharing() === FALSE
		) {
			return 'MarketDeviceDraft::record';
		}

		if($eMarketDeviceLocked->isSilent() === FALSE) {
			return 'MarketDeviceDraft::record.reachable';
		}

		// L'envoi au TPE se lit sous le verrou du poste, que son envoi prend aussi (MarketDeviceLib::writeReturn())
		if(\payment\TerminalLib::getSentAtByMarketDevice($eMarketDevice, forUpdate: TRUE) !== NULL) {
			return 'MarketDeviceDraft::record';
		}

		$eMarketDeviceDraftLocked = MarketDeviceDraft::model()
			->select(['id', 'structure', 'market', 'marketDevice', 'draft', 'revision', 'startedAt', 'customer', 'total', 'content', 'transferredFrom'])
			->whereId($e['id'])
			->whereMarketDevice($eMarketDevice)
			->whereStatus(MarketDeviceDraft::OPEN)
			->whereDraft('!=', NULL)
			->option('for-update')
			->get();

		if(
			$eMarketDeviceDraftLocked->empty() or
			$eMarketDeviceDraftLocked['revision'] !== $e['revision']
		) {
			return 'MarketDeviceDraft::record';
		}

		$e->merge($eMarketDeviceDraftLocked);

		return NULL;

	}

	/**
	 * La vente en cours `$e`, enregistrée depuis le panneau de clôture, quitte la liste de son poste et y laisse sa
	 * pierre tombale, qui désigne ce poste lui-même (voir la classe) : son partage suivant rend son id dans
	 * `transferred`, et la tablette l'efface sans encaisser de nouveau. Une ligne qui porte déjà la pierre tombale
	 * d'un autre poste la garde, comme au transfert : la pierre tombale de l'enregistrement part sur une ligne neuve.
	 * L'appelant tient le verrou du poste et de la ligne (lockForRecording()).
	 */
	public static function closeRecorded(MarketDevice $eMarketDevice, MarketDeviceDraft $e): void {

		$e->expects(['id', 'structure', 'market', 'draft', 'revision', 'startedAt', 'customer', 'total', 'content', 'transferredFrom']);

		$values = [
			'transferredFrom' => $eMarketDevice,
			'transferredDraft' => $e['draft'],
			'transferredAt' => MarketDeviceDraft::model()->now(),
			'draft' => NULL,
		];

		if($e['transferredFrom']->notEmpty()) {

			self::close($eMarketDevice, $e);

			$eMarketDeviceDraftRecorded = new MarketDeviceDraft($values + [
				'structure' => $e['structure'],
				'market' => $e['market'],
				'marketDevice' => $eMarketDevice,
				'revision' => $e['revision'],
				'status' => MarketDeviceDraft::OPEN,
				'startedAt' => $e['startedAt'],
				'customer' => $e['customer'],
				'total' => $e['total'],
				'content' => $e['content'],
			]);

			self::create($eMarketDeviceDraftRecorded);

		} else {

			$e->merge($values);

			self::update($e, array_keys($values));

		}

	}

	/**
	 * La vente en cours `$draft` du poste a-t-elle été enregistrée depuis le panneau de clôture : sa pierre tombale
	 * désigne ce poste lui-même. L'appelant tient le verrou du poste, que l'enregistrement prend aussi.
	 */
	public static function isRecorded(MarketDevice $eMarketDevice, int $draft): bool {

		return MarketDeviceDraft::model()
			->whereMarketDevice($eMarketDevice)
			->whereTransferredFrom($eMarketDevice)
			->whereTransferredDraft($draft)
			->exists();

	}

	/**
	 * La vente en cours `$draft` du poste est-elle partie sur un autre appareil : sa pierre tombale vit chez un autre
	 * poste. Celle d'une vente enregistrée depuis la clôture désigne son propre poste (isRecorded()). L'appelant tient
	 * le verrou du poste, que le transfert prend aussi.
	 */
	public static function isTaken(MarketDevice $eMarketDevice, int $draft): bool {

		return MarketDeviceDraft::model()
			->whereTransferredFrom($eMarketDevice)
			->whereTransferredDraft($draft)
			->whereMarketDevice('!=', $eMarketDevice)
			->exists();

	}

}
?>
