<?php
namespace selling;

/**
 * Les postes de caisse vus du site : le bloc du panneau de clôture, la phrase de l'écran de la caisse et la section
 * « Postes de caisse » des Réglages de la caisse, en trois blocs qu'une action renvoie un par un. Le garde de la
 * déconnexion aussi, que le menu du compte pose sur toutes les pages connectées.
 */
class MarketDeviceUi {

	/**
	 * « de Anatole Vernier », « d'Alice Décor, Odile Presse et Marie Durand » : l'élision devant une voyelle, pas devant un
	 * h, comme `\entry\IntentionUi::of()`, mais sans toucher à la casse d'un nom propre. La liste vient de
	 * MarketDeviceLib::nameSellers(), vide dès qu'un compte est fermé : l'appelant écrit alors sa phrase sans nom.
	 */
	public static function getOfSellers(\Collection $cUser): string {

		$users = [];

		foreach($cUser as $eUser) {
			$users[] = $eUser->getName();
		}

		$last = array_pop($users);
		$sellers = ($users === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $users), 'last' => $last]);

		$first = \Normalizer::normalize(mb_strtolower(mb_substr($sellers, 0, 1)), \Normalizer::FORM_D)[0];

		return in_array($first, ['a', 'e', 'i', 'o', 'u', 'y'], TRUE) ? s("d'{value}", $sellers) : s("de {value}", $sellers);

	}

	/**
	 * Le bouton d'annulation de l'écran de la caisse, ou, tant qu'un poste est ouvert, la phrase qui le remplace
	 * (Market::deviceOpenCancel). Un poste rendu ne retient plus l'annulation : seule la suppression du marché reste
	 * refusée (Sale::market.devices). Un marché qui a des ventes, clos ou annulé ne s'annule pas : la zone reste vide,
	 * et présente, pour que la prise et le rendu d'un poste la remplacent seule, quel que soit son état.
	 */
	public function getMarketCancel(Sale $eSaleMarket, \Collection $ccSale, \Collection $cMarketDevice, \Collection $cUser): string {

		if(
			$ccSale->notEmpty() or
			$eSaleMarket['closed'] or
			$eSaleMarket['preparationStatus'] === Sale::CANCELED
		) {
			return '<div id="market-device-cancel"></div>';
		}

		if($cMarketDevice->notEmpty()) {
			return $this->getMarketInfo($cMarketDevice, $cUser);
		}

		$h = '<div id="market-device-cancel" class="market-default-cancel">';
			$h .= '<a data-ajax="/selling/sale:doUpdateCanceledCollection" post-ids="'.$eSaleMarket['id'].'" data-confirm="'.s("Voulez-vous annuler la caisse enregistreuse ?").'" class="btn btn-lg btn-outline-primary">'.s("Annuler la caisse enregistreuse").'</a>';
		$h .= '</div>';

		return $h;

	}

	protected function getMarketInfo(\Collection $cMarketDevice, \Collection $cUser): string {

		$devices = $cMarketDevice->count();

		if($cUser->empty()) {
			$h = p("Un poste de caisse est ouvert sur ce marché.", "{value} postes de caisse sont ouverts sur ce marché.", $devices);
		} else {
			$h = p("Le poste de caisse {ofSellers} est ouvert sur ce marché.", "Les postes de caisse {ofSellers} sont ouverts sur ce marché.", $devices, ['ofSellers' => self::getOfSellers($cUser)]);
		}

		return \main\DesignUi::getCallout('info', $h, 'market-default-info', ['id' => 'market-device-cancel']);

	}

	/**
	 * Les scripts du moteur de l'appareil, communs à la caisse et au garde de la déconnexion : le stockage, le sceau,
	 * la file et ses envois, et la vente en cours, dont le rendu d'un poste lit le montant et la carte. Chaque écran
	 * qui les pose ajoute ensuite le sien.
	 */
	public static function addEngine(): void {

		\Asset::js('selling', 'marketDeviceStore.js');
		\Asset::js('selling', 'marketDeviceSeal.js');
		\Asset::js('selling', 'marketDeviceQueue.js');
		\Asset::js('selling', 'marketDeviceSend.js');
		\Asset::js('selling', 'marketDeviceDraft.js');

	}

	/**
	 * Le garde de la déconnexion : avant qu'elle parte, cet appareil envoie les ventes qu'il garde pour ce compte,
	 * puis rend ses postes et les oublie (SellingMarketDeviceLogout). S'il reste des ventes à envoyer, la déconnexion
	 * demande confirmation, sur l'un des deux textes portés ici, le nombre de ventes n'étant connu que de l'appareil.
	 *
	 * Le garde suit le menu du compte sur toutes les pages connectées, ce qui lui fait aussi tenir deux écritures au
	 * chargement de la page. Pour un compte dont une structure a la caisse sur appareil, il écrit le dernier contact,
	 * le seul utilisateur dont la caisse se rouvre sans réseau. Pour un compte dont aucune structure ne l'a, il
	 * efface ce dernier contact, et désinscrit le service worker de la caisse que l'appareil garderait d'un autre
	 * compte, sauf tant que l'appareil tient un poste (SellingMarketDeviceUnregister).
	 */
	public static function getLogoutGuard(\user\User $eUser, \Collection $ccStructureUser): string {

		// La caisse sur l'appareil coupée, aucun appareil ne tient de poste, et le script du service worker se désinscrit lui-même
		if(SellingSetting::isMarketDeviceActive() === FALSE) {
			return '';
		}

		// Le garde suit le menu du compte, sur toutes les pages, et non la caisse : ses fichiers se demandent avec le
		// nœud qu'ils lisent. Le gabarit importe les assets après avoir construit l'en-tête (RootTemplate), ce qui
		// leur fait atteindre la page
		if(self::hasMarketDevice($ccStructureUser) === FALSE) {

			\Asset::js('selling', 'marketDeviceUnregister.js');

			return '<span class="hide" onrender="SellingMarketDeviceUnregister.run()"></span>';

		}

		self::addEngine();
		\Asset::js('selling', 'marketDeviceLogout.js');

		$waitingOne = p("Une vente de cet appareil n'est pas encore envoyée. Elle reste sur cet appareil et partira à votre prochaine connexion depuis celui-ci. Vous déconnecter quand même ?", "{value} ventes de cet appareil ne sont pas encore envoyées. Elles restent sur cet appareil et partiront à votre prochaine connexion depuis celui-ci. Vous déconnecter quand même ?", 1);
		$waitingMany = p("Une vente de cet appareil n'est pas encore envoyée. Elle reste sur cet appareil et partira à votre prochaine connexion depuis celui-ci. Vous déconnecter quand même ?", "{value} ventes de cet appareil ne sont pas encore envoyées. Elles restent sur cet appareil et partiront à votre prochaine connexion depuis celui-ci. Vous déconnecter quand même ?", 2, ['value' => '{value}']);

		return '<span class="hide" id="market-device-logout" data-user="'.$eUser['id'].'" data-send-timeout="'.MarketDeviceLib::SEND_TIMEOUT.'" data-waiting-one="'.encode($waitingOne).'" data-waiting-many="'.encode($waitingMany).'" onrender="SellingMarketDeviceLogout.touch(this)"></span>';

	}

	/**
	 * Les structures du compte sont rangées par type, une collection par type (`StructureLib::getOnline()`). Leurs
	 * fonctionnalités arrivent avec elles, rangées dans le mémo de `conf()` par la page (`main/main/lib/Page.l.php`).
	 */
	protected static function hasMarketDevice(\Collection $ccStructureUser): bool {

		foreach($ccStructureUser as $cStructure) {

			foreach($cStructure as $eStructure) {

				if($eStructure->conf(\structure\Feature::class)['hasMarket']) {
					return TRUE;
				}

			}

		}

		return FALSE;

	}

	/**
	 * Les scripts de la caisse de l'appareil, après ceux du moteur : le calcul de caisse, la carte de la vente en
	 * cours au TPE, l'écran qui la montre, son partage avec les autres postes de caisse et l'impression de son ticket. La marque les pose sur chaque écran de la caisse, dont la liste montre les ventes de l'appareil.
	 */
	public static function addScreen(): void {

		self::addEngine();
		\Asset::js('selling', 'marketCalculation.js');
		\Asset::js('selling', 'marketDeviceCharge.js');
		\Asset::js('selling', 'marketDeviceWallet.js');
		\Asset::js('selling', 'marketDeviceSale.js');
		\Asset::js('selling', 'marketDeviceShare.js');
		\Asset::js('selling', 'marketDeviceTicket.js');

	}

	/**
	 * L'écran de vente de l'appareil, posé une fois sous drapeau sur l'écran de la caisse : ce que la vente en cours
	 * calcule et juge sans le serveur (`MarketDeviceLib::getScreen()`), les messages de ses refus, et les gabarits
	 * que SellingMarketDeviceSale clone, la vente, la ligne d'un règlement, le panneau d'envoi du ticket par e-mail,
	 * celui de remise, celui du client et le ticket.
	 * La ligne de la liste est rendue avec la liste (`MarketUi::getSales()`), sur tous les écrans de la caisse, et les
	 * scripts avec la marque (getMark()). Rien n'y désigne une vente : l'écran ne montre que ce que l'appareil garde.
	 */
	public function getScreen(Sale $eSaleMarket, Sale $eSaleTemplate, \Collection $cItemMarket, \Collection $cMethod, array $screen): string {

		$h = '<div id="market-device-screen" class="hide" '.attr('data-market-device-screen', json_encode($screen)).' '.attr('data-market-device-messages', json_encode($this->getRefusals())).' '.attr('data-market-device-labels', json_encode($this->getLabels())).' onrender="SellingMarketDeviceSale.wakeup()">';
			$h .= '<template data-market-device-template="sale">'.new MarketUi()->displaySale($eSaleTemplate, new \Collection(), $eSaleMarket, $cItemMarket, $cMethod).'</template>';
			$h .= '<template data-market-device-template="payment">'.new MarketUi()->getPaymentTemplate($eSaleTemplate, $cMethod).'</template>';
			$h .= new MarketUi()->getTicketEmailTemplate();
			$h .= new SaleUi()->getDiscountTemplate($eSaleTemplate);
			$h .= new SaleUi()->getCustomerTemplate($eSaleTemplate);
			$h .= new MarketUi()->getTicketTemplate($eSaleTemplate, $cItemMarket);
			$h .= new MarketUi()->getCorrectTemplate();
		$h .= '</div>';

		return $h;

	}

	/**
	 * La grille du client choisi sur l'écran de l'appareil, un article du marché par entrée : ses prix et ses paliers
	 * (`MarketDeviceLib::getScreenGrid()`), et le texte de chaque palier, que l'appareil pose tel quel sans savoir
	 * formater une unité. Une liste et non un objet indexé : sans article à grille, l'objet partirait en tableau vide.
	 */
	public function getGrid(\Collection $cItemMarket): array {

		$grid = [];

		foreach($cItemMarket as $eItemMarket) {

			$grid[] = ['parent' => $eItemMarket['id']] + $eItemMarket['screenGrid'] + [
				'volumes' => array_map(fn(array $step) => \product\ProductUi::getVolumeText($step, $eItemMarket['unit'], $eItemMarket['packaging']), $eItemMarket['priceSteps'])
			];

		}

		return $grid;

	}

	/** Le texte de la pastille du remplacement d'un mode de règlement (showReplaced()), avec les deux modes. */
	protected function getLabels(): array {

		return [
			'replaced' => s("{from} remplacé par {to}", ['from' => '{from}', 'to' => '{to}']),
		];

	}

	/**
	 * Ce que dit le remplacement d'un mode de règlement sur une vente payée que l'appareil n'a pas en mémoire (lot
	 * R19b), porté par l'écran de la vente reçue, qui n'a pas celui de la caisse : la pastille quand il est pris, et
	 * pourquoi il ne l'est pas.
	 */
	public function getReplaceMessages(): array {

		$messages = [
			'replaced' => $this->getLabels()['replaced'],
		];

		foreach(['MarketDevice::replaceSaleRefused', 'MarketDevice::replaceService', 'MarketDevice::replaceRetry', 'MarketDevice::replaceDenied', 'MarketDevice::replaceSealFailed'] as $fqn) {
			$messages[$fqn] = AlertUi::getError($fqn, []);
		}

		return $messages;

	}

	/** Les refus d'une correction ou d'une annulation lancée depuis la page d'une vente reçue, qui n'a pas l'écran de la caisse. */
	public function getCorrectMessages(): array {

		$messages = [];

		foreach(['MarketDevice::correctRefused', 'MarketDevice::reverseRefused', 'MarketDevice::payClosed', 'MarketDevice::payOffline', 'MarketDevice::payDisconnected', 'MarketDevice::payDenied', 'Item::price.bounds'] as $fqn) {
			$messages[$fqn] = AlertUi::getError($fqn, []);
		}

		return $messages;

	}

	/**
	 * Les refus que la vente en cours de l'appareil oppose avant de tirer un numéro ou d'envoyer un différé
	 * (`SellingMarketDeviceDraft`), avec les messages que l'écran en ligne montre pour les mêmes refus. Un différé
	 * refusé par un 4xx qui n'est pas lisible montre `Sale::canNotSell`.
	 */
	protected function getRefusals(): array {

		$refusals = [];

		foreach([
			'Item::number.empty', 'Item::price.locked', 'Item::price.bounds', 'Item::unitPrice.check',
			'Item::unitPriceDiscount.value', 'Item::unitPriceDiscount.negative', 'Item::unitPriceDiscount.division', 'Item::number.division', 'Item::unitPrice.division',
			'Market::emptyPayment', 'Market::inconsistencyTotal', 'Market::inconsistencyTotalExcess', 'Market::inconsistencyTotalMismatch',
			'Market::paymentNegative', 'Market::paymentPositive',
			'Sale::market.items', 'Sale::market.payments', 'Sale::market.discount', 'Sale::market.customer',
			'Sale::discountPercent.discountable', 'Sale::discountValue.discountable',
			'Sale::customer.check', 'Sale::canNotSell', 'Sale::market.checkout', 'MarketDevice::correctRefused', 'MarketDevice::reverseRefused',
			'MarketDevice::chargeFrozen', 'MarketDevice::chargePaidFrozen', 'MarketDevice::chargePaid', 'MarketDevice::chargeRemainder', 'MarketDevice::chargeExcess',
			'MarketDevice::chargeRemainderAmount', 'MarketDevice::chargeRemainderReader', 'MarketDevice::chargeNotPaid', 'MarketDevice::chargeRequired',
			'MarketDevice::walletCustomer', 'MarketDevice::walletRefused', 'MarketDevice::walletAmount', 'MarketDevice::walletNotPaid',
			'MarketDevice::ticketRefused', 'MarketDevice::ticketSealFailed', 'Sale::ticket.email', 'MarketDevice::replaceRefused', 'MarketDevice::replaceSealFailed',
			'MarketDevice::replaceSaleRefused', 'MarketDevice::replaceRetry', 'MarketDevice::replaceDenied',
			'MarketDevice::payClosed', 'MarketDevice::draftClosed', 'MarketDevice::payOffline', 'MarketDevice::payDisconnected', 'MarketDevice::payDenied', 'MarketDevice::payCard', 'MarketDevice::payChanged', 'MarketDevice::payFailed',
			'MarketDevice::payCorrectionRefused', 'MarketDeviceDraft::transfer.waiting',
		] as $fqn) {
			$refusals[$fqn] = AlertUi::getError($fqn, []);
		}

		$refusals['Payment::amountIncludingVat.check'] = \payment\AlertUi::getError('Payment::amountIncludingVat.check');

		return $refusals;

	}

	/**
	 * La marque du poste de cet appareil, à droite de la date du marché, sous drapeau. Ses états sont rendus ici et
	 * SellingMarketDevice montre celui de l'appareil, qui seul sait s'il tient un poste : rien sans poste, la caisse se
	 * chargeant depuis la liste des ventes (MarketUi::getSales()), puis le poste ouvert, des ventes qui attendent le
	 * réseau, un envoi en cours, une vente qui attend SumUp, la fermeture demandée qui attend le réseau, une vente que le serveur a refusée, une
	 * fermeture qu'il a refusée, une session à rétablir avant d'envoyer
	 * ou, sans l'offre, avant de payer, et un rôle de vente que le serveur dit retiré, qui ne mène nulle part : la page
	 * Postes de caisse est fermée à ce compte. Le nombre de ventes à envoyer s'écrit dans le texte que porte `data-market-device-waiting`, et la reconnexion revient à l'écran de la caisse. Hors
	 * ligne, la fermeture demandée le dit, et le panneau du poste s'ouvre depuis le gabarit `data-market-device-panel`,
	 * qui entre dans l'instantané avec la marque.
	 *
	 * `data-offline` arme l'appareil pour encaisser sans réseau, avec l'offre seulement (`Sale::acceptMarketOffline()`) :
	 * sans lui, le moteur ne garde aucun écran, n'inscrit aucun service worker, efface les écrans gardés de cette
	 * structure, et ne retire le service worker, commun à l'appareil, que si aucune autre structure n'y garde d'écran
	 * (`SellingMarketDeviceShell.disarm()`).
	 *
	 * `data-selling` dit que la page est rendue sur un marché qui vend pour l'appareil : quand le serveur dit ensuite le
	 * contraire, la page se relit (`SellingMarketDevice.leaveSelling()`).
	 *
	 * Hors drapeau, la marque reste posée en mode vidange (`marketDeviceDrain`, lot L3f), le temps que le poste encore
	 * ouvert du connecté envoie sa file et se rende, sans jamais proposer d'en charger un autre. Elle n'y porte jamais
	 * `data-offline` : la page y désarme l'appareil comme toute caisse sans l'offre.
	 */
	public function getMark(Sale $eSaleMarket, \user\User $eUser, string $version, ?array $terminalCharge): string {

		$session = $eSaleMarket->acceptMarketDeviceSession();

		if(
			$session === FALSE and
			$eSaleMarket['marketDeviceDrain'] === FALSE
		) {
			return '';
		}

		self::addScreen();
		// submitServer() de marketDevice.js lit la déconnexion : la caisse demande elle-même ce dont son script dépend
		\Asset::js('selling', 'marketDeviceLogout.js');
		\Asset::js('selling', 'marketDevice.js');
		\Asset::js('selling', 'marketDeviceShell.js');

		// En ligne, la marque mène à la page Postes de caisse, où l'appareil montre son poste (SellingMarketDevice.showOwn())
		$urlDevices = SaleUi::urlMarketPage($eSaleMarket, 'postes');

		$h = ' <span id="market-device-mark" data-structure="'.$eSaleMarket['structure']['id'].'" data-market="'.$eSaleMarket['id'].'" data-user="'.$eUser['id'].'" data-version="'.encode($version).'" data-market-url="'.SaleUi::urlMarketDevice($eSaleMarket).'" data-send-timeout="'.MarketDeviceLib::SEND_TIMEOUT.'" '.(($terminalCharge === NULL) ? '' : 'data-charge-route="'.encode($terminalCharge['route']).'" data-charge-unreached="'.encode(json_encode($terminalCharge['unreached'])).'" ').($session ? 'data-share-drafts="'.SellingSetting::MARKET_DEVICE_DRAFTS.'" ' : '').(($session and $eSaleMarket->isMarketSelling()) ? 'data-selling ' : '').(($session and $eSaleMarket->isMarketClosed()) ? 'data-closed ' : '').($eSaleMarket->acceptMarketOffline() ? 'data-offline ' : '').attrs($this->getReturnMessages()).' onrender="SellingMarketDeviceSend.readTimeout(this); SellingMarketDeviceCharge.readTerminal(this); SellingMarketDevice.resume()">';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge bg-white color-secondary" data-market-device-state="open">'.\Asset::icon('cloud-check').' '.s("Poste de caisse ouvert").(($eSaleMarket['marketDevicesOpen'] >= 2) ? ' '.\main\DesignUi::getCounter($eSaleMarket['marketDevicesOpen']) : '').'</a>';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge badge-warning" data-market-device-state="offline">'.\Asset::icon('wifi-off').' '.s("Hors ligne").'</a>';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge badge-warning" data-market-device-state="queued">'.\Asset::icon('wifi-off').' <span data-market-device-waiting="'.encode(s("Hors ligne · {value} à envoyer", ['value' => '{value}'])).'"></span></a>';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge bg-white color-secondary" data-market-device-state="sending">'.\Asset::icon('arrow-repeat').' <span data-market-device-waiting="'.encode(s("Envoi · {value} à envoyer", ['value' => '{value}'])).'"></span></a>';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge bg-white color-secondary" data-market-device-state="terminal">'.\Asset::icon('hourglass-split').' <span data-market-device-waiting="'.encode(s("Attente de {provider} · {value} à envoyer", ['provider' => \payment\TerminalUi::getName(), 'value' => '{value}'])).'"></span></a>';
			$h .= '<a class="hide btn btn-badge btn-sm badge bg-white color-secondary" data-market-device-state="returning">'.\Asset::icon('arrow-repeat').' '.s("Fermeture demandée").'</a>';
			$h .= '<a class="hide btn btn-badge btn-readonly btn-sm badge badge-warning" data-market-device-state="closing">'.\Asset::icon('wifi-off').' '.s("Hors ligne · fermeture demandée").'</a>';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge badge-danger" data-market-device-state="refused">'.\Asset::icon('x-circle-fill').' '.s("Vente refusée").'</a>';
			$h .= '<a href="'.$urlDevices.'" class="hide btn btn-badge btn-sm badge badge-danger" data-market-device-state="returnRefused">'.\Asset::icon('x-circle-fill').' '.s("Fermeture refusée").'</a>';
			$h .= '<a href="/user/log:form?redirect='.urlencode(SaleUi::urlMarketDevice($eSaleMarket)).'" data-ajax-navigation="never" class="hide btn btn-badge btn-sm badge badge-warning" data-market-device-state="login">'.\Asset::icon('person-lock').' <span data-market-device-waiting="'.encode(s("Me reconnecter · {value} à envoyer", ['value' => '{value}'])).'"></span></a>';
			$h .= '<a href="/user/log:form?redirect='.urlencode(SaleUi::urlMarketDevice($eSaleMarket)).'" data-ajax-navigation="never" class="hide btn btn-badge btn-sm badge badge-warning" data-market-device-state="disconnected">'.\Asset::icon('person-lock').' '.s("Me reconnecter").'</a>';
			$h .= '<a class="hide btn btn-badge btn-readonly btn-sm badge badge-danger" data-market-device-state="denied">'.\Asset::icon('person-lock').' '.s("Accès aux ventes retiré").'</a>';
			$h .= '<a class="hide btn btn-badge btn-readonly btn-sm badge badge-danger" data-market-device-state="deniedQueued">'.\Asset::icon('person-lock').' <span data-market-device-waiting="'.encode(s("Accès aux ventes retiré · {value} à envoyer", ['value' => '{value}'])).'"></span></a>';
			$h .= '<a href="/user/log:form?redirect='.urlencode(SaleUi::urlMarketDevice($eSaleMarket)).'" data-ajax-navigation="never" class="hide btn btn-badge btn-sm badge badge-warning" data-market-device-state="returnLogin">'.\Asset::icon('person-lock').' '.s("Me reconnecter · fermeture demandée").'</a>';
			$h .= '<template data-market-device-panel data-title="'.encode(self::getDeviceTitle()).'">'.$this->getDeviceBody($eUser).'</template>';
			$h .= $this->getOfflinePages();
		$h .= '</span>';

		return $h;

	}

	/**
	 * Ce que le corps de la caisse dit, hors ligne, à la place d'une page qui ne s'ouvre qu'avec le réseau
	 * (SellingMarketDevice.paintOffline()), et le panneau de la clôture. La marque les porte pour qu'ils entrent dans
	 * l'instantané avec elle.
	 */
	protected function getOfflinePages(): string {

		$back = '<a class="btn btn-primary" onclick="SellingMarketDevice.leaveOffline()">'.s("Revenir à la vente").'</a>';

		$pages = [
			'items' => [s("Les articles reviennent avec le réseau"), s("Vous pouvez continuer à vendre.")],
			'sales' => [s("Les ventes du marché reviennent avec le réseau"), s("Celles de cet appareil restent dans la liste des ventes.")],
			'settings' => [s("Les réglages reviennent avec le réseau"), s("Vous pouvez continuer à vendre.")],
			'postes' => [s("Les postes de caisse reviennent avec le réseau"), s("Vous pouvez continuer à vendre.")],
			'sale' => [s("Le détail de cette vente revient avec le réseau"), s("Vous pouvez continuer à vendre.")],
		];

		$h = '';

		foreach($pages as $page => [$title, $text]) {
			$h .= '<template data-market-device-offline-page="'.$page.'">'.\main\DesignUi::getBlockEmpty($title, $text, $back).'</template>';
		}

		$h .= '<template data-market-device-offline-page="close" data-title="'.encode(s("Clôturer la caisse")).'">'.\main\DesignUi::getBlockEmpty(s("Le marché se clôture avec le réseau"), s("Vous pouvez continuer à vendre.")).'</template>';

		return $h;

	}

	/**
	 * Tout ce que l'écran de la caisse charge sous drapeau, posé par l'écran comme par sa coquille : hors ligne, la
	 * coquille ne rouvre l'écran qu'avec les fichiers qu'elle a mis en cache. Le gabarit pose les siens. Les écrans
	 * qui posent déjà certains de ces fichiers les gardent, un fichier ne se posant qu'une fois.
	 */
	public static function addMarket(): void {

		self::addScreen();
		// submitServer() de marketDevice.js lit la déconnexion : la caisse demande elle-même ce dont son script dépend
		\Asset::js('selling', 'marketDeviceLogout.js');
		\Asset::js('selling', 'marketDevice.js');
		\Asset::js('selling', 'marketDeviceShell.js');

		\Asset::css('selling', 'market.css');
		\Asset::js('selling', 'market.js');
		\Asset::js('selling', 'marketFamily.js');

		\Asset::css('payment', 'payment.css');
		\Asset::js('payment', 'payment.js');

		\Asset::css('selling', 'sale.css');
		\Asset::js('selling', 'sale.js');

		// Ceux que les UI de l'écran posent à leur construction : la coquille ne construit aucune de ces UI
		\Asset::css('util', 'form.css');
		\Asset::js('util', 'form.js');

		\Asset::css('selling', 'merchant.css');
		\Asset::js('selling', 'merchant.js');

		\Asset::css('product', 'priceInitial.css');
		\Asset::js('product', 'priceInitial.js');
		\Asset::js('product', 'priceInput.js');

		\Asset::css('selling', 'customer.css');
		\Asset::js('selling', 'customer.js');
		\Asset::css('sequence', 'crop.css');

		// La vignette d'un vendeur, sur chaque vente de la liste et dans le gabarit du panneau du poste
		// (\user\UserUi::getVignette(), par le constructeur de \media\MediaUi), et ses initiales quand sa photo échoue
		\Asset::js('media', 'media.js');
		\Asset::js('media', 'user-vignette.js');
		\Asset::js('media', 'vignette.js');
		\Asset::css('media', 'upload.css');
		\Asset::js('media', 'upload.js');
		\Asset::js('media', 'conf.js');

	}

	/**
	 * Le chargement de la caisse, qui tient la place de l'accueil sous drapeau tant que l'appareil ne tient pas son
	 * poste de caisse, écran gardé (planche R15, A1). Un bloc par état de l'écran, que l'appareil montre
	 * (SellingMarketDevice.getScreenState()). Le chargement en cours attend la prise du poste de caisse, puis l'écran
	 * gardé pour la coquille ; si l'écran n'a pas pu être gardé, le bouton devient « Réessayer », qui recharge
	 * l'accueil de la caisse et donc remonte l'écran à garder. La caisse que l'appareil n'a jamais chargée l'accueille
	 * comme un écran qu'on découvre (R15c, K2).
	 */
	public function getScreenLoad(Sale $eSaleMarket): string {

		$title = s("Ouvrez un poste de caisse sur cet appareil");
		$text = $eSaleMarket->acceptMarketOffline() ?
			s("Les ventes de cet appareil seront à votre nom. Il encaisse même si le réseau coupe pendant le marché.") :
			s("Les ventes de cet appareil seront à votre nom. Sans réseau, les ventes ne peuvent pas être payées.");
		$take = '<a class="btn" onclick="SellingMarketDevice.take(this)">'.\Asset::icon('cash-register').' '.s("Ouvrir un poste de caisse").'</a>';

		$h = '<div class="market-default-info hide" '.self::getShown('load').'>';
			$h .= \main\DesignUi::getWelcome(
				$title,
				'<p>'.$text.'</p>',
				'',
				'<a class="btn btn-secondary market-device-take" onclick="SellingMarketDevice.take(this)">'.\Asset::icon('cash-register').' '.s("Ouvrir un poste de caisse").'</a>',
				class: 'util-welcome-neutral'
			);
			$h .= \payment\TerminalUi::getPromotion($eSaleMarket['structure'], $eSaleMarket['terminalPromotion'], 'market');
		$h .= '</div>';

		$h .= '<div class="util-block-todo market-default-info hide" '.self::getShown('pending').'>';
			$h .= '<h4>'.$title.'</h4>';
			$h .= '<p>'.$text.'</p>';
			$h .= '<a class="btn util-pending" data-market-device-retry="waiting">';
				$h .= '<span class="util-pending-label">'.s("Ouvrir un poste de caisse").'</span>';
				$h .= '<span class="util-pending-icon"><span class="util-animate-turn">'.\Asset::icon('hourglass-top').'</span></span>';
			$h .= '</a>';
			$h .= '<a href="'.SaleUi::urlMarketDevice($eSaleMarket).'" data-ajax-navigation="never" class="btn hide" data-market-device-retry="failed">'.s("Réessayer").'</a>';
		$h .= '</div>';

		$h .= '<div class="util-block-todo market-default-info hide" '.self::getShown('ended').'>';
			$h .= '<h4>'.s("Votre poste de caisse a été fermé").'</h4>';
			$h .= '<p>'.s("Il a été fermé depuis un autre appareil. Ouvrez de nouveau un poste de caisse pour continuer à vendre.").'</p>';
			$h .= $take;
		$h .= '</div>';

		$h .= '<div class="util-block-danger market-default-info hide" '.self::getShown('unsupported').'>';
			$h .= '<h4>'.s("Ce navigateur ne peut pas servir de caisse").'</h4>';
			$h .= '<p>'.s("Ouvrez la caisse dans un navigateur à jour, comme Chrome, Firefox ou Safari.").'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui ne se montre que dans certains états de l'écran de la caisse, nommés dans `$states`
	 * (SellingMarketDevice.getScreenState(), et `away` de SellingMarketDevice.getScreenShown()) : caché au rendu, l'appareil le montre une fois qu'il a relu son poste de
	 * caisse, et de nouveau quand une liste rendue par le serveur le remplace.
	 */
	public static function getShown(string $states): string {
		return 'data-market-device-shown="'.$states.'" onrender="SellingMarketDevice.showScreen(this)"';
	}

	/** L'inverse de getShown() : ce qui se montre, une fois le poste relu, hors des états nommés. */
	public static function getShownNot(string $states): string {
		return self::getShown($states).' data-market-device-shown-not="1"';
	}

	/**
	 * Le panneau qui charge la caisse sur l'appareil, ouvert depuis la liste des ventes. « Nouvelle vente » y mène
	 * aussi depuis le JS, qui écrit la même adresse (SellingMarketDevice, marketDevice.js).
	 */
	public static function urlLoad(Sale $eSaleMarket): string {
		return '/selling/marketDevice:load?market='.$eSaleMarket['id'];
	}

	public static function urlShell(string $version): string {
		return '/caisse/coquille?v='.$version;
	}

	/**
	 * L'adresse du service worker inscrite par l'écran de la caisse. Elle change à chaque version, parce qu'un
	 * `register()` à la même adresse ne fait rien : c'est le seul geste de la page qui installe le nouveau service
	 * worker sous un onglet resté ouvert (MarketDeviceLib::isWorkerServed()).
	 */
	public static function urlWorker(string $version): string {
		return '/caisse/service-worker.js?v='.$version;
	}

	/**
	 * Le nœud qui monte l'écran de la caisse rendu par le serveur, puis le garde comme instantané de cet utilisateur
	 * quand l'appareil tient son poste (SellingMarketDeviceShell). La version est celle de la coquille qui pourra le
	 * rouvrir, et du service worker qui doit être actif avant que l'instantané ne s'écrive.
	 */
	public function getMount(string $version): string {
		return '<div data-market-device-version="'.encode($version).'" data-market-device-worker="'.encode(self::urlWorker($version)).'" data-market-device-shell="'.encode(self::urlShell($version)).'" onrender="SellingMarketDeviceShell.mount(this)"></div>';
	}

	/**
	 * La coquille de la caisse, que le service worker garde et sert sans réseau : rien d'un compte, d'une structure
	 * ou d'un marché, seulement de quoi rouvrir l'instantané du dernier utilisateur vu sur l'appareil. Elle porte aussi
	 * les fichiers que la page cite sans balise, que le service worker met en cache avec ceux des balises.
	 */
	public function getShell(string $version): string {

		// La feuille des tickets ne se pose pas sur l'écran de la caisse, dont elle changerait l'impression : seul le
		// ticket imprimé sans réseau la lie, depuis le cache
		$assets = [
			\Asset::directory('util').'/lib/bootstrap-icons-1.13.1.svg',
			\Asset::getCssPath('selling', 'pdf.css')
		];

		$h = '<div data-market-device-version="'.encode($version).'" onrender="SellingMarketDeviceShell.restore(this)"></div>';
		$h .= '<script type="application/json" id="market-device-assets">'.json_encode($assets, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).'</script>';

		// Ce que la coquille montre quand elle ne peut rien rouvrir
		$h .= '<div class="market-device-unavailable hide" data-market-device-unavailable>';
			$h .= '<div class="util-block-danger">';
				$h .= '<h4>'.s("La caisse ne s'ouvre pas sans réseau").'</h4>';
				$h .= '<p>'.s("Hors ligne, elle ne s'ouvre que si elle a été chargée sur cet appareil avant la coupure. Réessayez quand le réseau revient, puis chargez-la.").'</p>';
				$h .= '<div class="util-buttons">';
					$h .= '<a class="btn btn-primary" onclick="location.reload()">'.s("Réessayer").'</a>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau ouvert à son adresse, ou rechargé, s'affiche sans l'écran de la caisse ni sa marque : il pose
	 * lui-même ses scripts et porte le poste dont il parle, que SellingMarketDevice lit alors sur lui.
	 */
	public function getLoad(Sale $eSaleMarket, \user\User $eUser): \Panel {

		self::addEngine();
		\Asset::js('selling', 'marketDevice.js');
		\Asset::js('selling', 'marketDeviceShare.js');

		$h = '<div class="util-block-danger hide" data-market-device-unsupported onrender="SellingMarketDevice.showUnsupported(this)">';
			$h .= '<h4>'.s("Ce navigateur ne peut pas servir de caisse").'</h4>';
			$h .= '<p>'.s("Il ne sait pas garder les ventes sur cet appareil quand le réseau manque. Ouvrez la caisse dans un navigateur à jour, comme Chrome, Firefox ou Safari.").'</p>';
		$h .= '</div>';

		$h .= '<div data-market-device-supported>';
		$h .= \main\DesignUi::getWeigh(
			'info',
			'cloud-arrow-down',
			NULL,
			s("{market}, {date}.", ['market' => encode($eSaleMarket['customer']->getName()), 'date' => \util\DateUi::textual($eSaleMarket['deliveredAt'])]),
			[
				['icon' => 'person-badge', 'text' => s("Un poste de caisse permet de vendre depuis cet appareil. Il devra être fermé en fin de marché.")],
			],
			[],
			TRUE,
			'<a class="btn btn-primary" onclick="SellingMarketDevice.take(this)">'.\Asset::icon('cash-register').' '.s("Ouvrir un poste de caisse").'</a>'
		);
		$h .= '</div>';

		return new \Panel(
			id: 'panel-market-device-load',
			title: s("Ouvrir un poste de caisse sur cet appareil"),
			body: $h,
			attributes: $this->getPanelContext($eSaleMarket, $eUser)
		);

	}

	protected static function getDeviceTitle(): string {
		return s("Poste de caisse de cet appareil");
	}

	/**
	 * Le poste qui attend une carte, dans le panneau et dans les Réglages : l'appareil qui tient le poste y pose
	 * l'heure de la vente, qu'il connait seul. Sans elle, l'écran date l'envoi, seule heure que le serveur connaisse :
	 * le panneau sous son titre (getChargingSent()), les Réglages par le texte de `MarketDevice::returnCharging`
	 * (Alert.u.php), qui n'a pas de titre au-dessus de lui.
	 */
	protected static function getChargingLabel(): string {
		return s("Le poste pourra se fermer une fois la vente de {time} payée ou son envoi annulé.", ['time' => '{time}']);
	}

	protected static function getChargingSent(string $createdAt): string {
		return s("Envoyée au TPE à {time}. Le poste pourra se fermer une fois cette carte payée ou son envoi annulé.", ['time' => \util\DateUi::numeric($createdAt, \util\DateUi::TIME_HOUR_MINUTE)]);
	}

	/**
	 * Le panneau du poste de cet appareil, rendu sans poste dans le gabarit de la marque, que l'appareil ouvre hors
	 * ligne (planche Q4-A) : l'heure d'ouverture et les ventes reçues sont celles que l'appareil a gardées, et il les
	 * écrit dans les lignes `data-market-device-poste` (SellingMarketDevice.showPoste()). Hors ligne, « Fermer le
	 * poste » prend le libellé que porte `data-market-device-offline-label`.
	 */
	protected function getDeviceBody(\user\User $eUser): string {

		// Le gabarit ne s'ouvre que hors ligne, où l'image d'une vignette, servie hors de la coquille, ne se charge pas :
		// les initiales, rendues sans image, tiennent sa place
		$eUserOffline = clone $eUser;
		$eUserOffline['vignette'] = NULL;

		$h = $this->getPoste($eUserOffline, new MarketDevice());

		$h .= $this->getPosteBlocks(new MarketDevice());

		// Une vente refusée retient le poste sur l'appareil, que la caisse seule connait : elle montre l'un des deux
		$h .= '<div class="form-group mt-2" data-market-device-returnable>';
			$h .= '<a class="btn btn-primary" onclick="SellingMarketDevice.close(this)" data-market-device-close="'.encode(s("Fermer le poste de caisse, {value} à envoyer", ['value' => '{value}'])).'" data-market-device-offline-label="'.encode(s("Fermer le poste de caisse quand tout est parti")).'">'.s("Fermer le poste de caisse").'</a>';
		$h .= '</div>';

		$h .= $this->getPosteRefused(TRUE);

		return $h;

	}

	/**
	 * Ce que l'écran dit d'un poste ouvert, dans le gabarit de la marque sans poste (getDeviceBody()), et sur la page
	 * Postes de caisse pour chaque poste ouvert, que l'appareil qui le tient montre (getOpen()). Sans poste, les lignes
	 * de l'heure d'ouverture et des ventes reçues attendent les valeurs de l'appareil. Dans les deux cas, l'appareil
	 * écrit le nombre de ventes à envoyer et l'absence du réseau.
	 */
	protected function getPoste(\user\User $eUser, MarketDevice $eMarketDevice): string {

		$h = '<dl class="util-presentation util-presentation-1">';

			$h .= '<dt>'.s("Vendeur").'</dt>';
			$h .= '<dd>'.$this->getSeller($eUser).'</dd>';

			if($eMarketDevice->notEmpty()) {

				$h .= '<dt>'.s("Ouvert").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eMarketDevice['createdAt'], \util\DateUi::TIME_HOUR_MINUTE).'</dd>';
				$h .= '<dt>'.s("Ventes reçues").'</dt>';
				$h .= '<dd>'.$eMarketDevice['sales'].'</dd>';

			} else {

				$h .= '<dt class="hide" data-market-device-poste="opened">'.s("Ouvert").'</dt>';
				$h .= '<dd class="hide" data-market-device-poste="opened"></dd>';
				$h .= '<dt class="hide" data-market-device-poste="received">'.s("Ventes reçues").'</dt>';
				$h .= '<dd class="hide" data-market-device-poste="received"></dd>';

			}

			$none = '<span class="util-empty">'.s("Aucune").'</span>';

			$h .= '<dt>'.s("À envoyer").'</dt>';
			$h .= '<dd data-market-device-poste="waiting" '.attr('data-market-device-none', $none).'>'.$none.'</dd>';
			$h .= '<dt class="hide" data-market-device-poste="network">'.s("Réseau").'</dt>';
			$h .= '<dd class="hide" data-market-device-poste="network" data-since="'.encode(s("Absent depuis {value}", ['value' => '{value}'])).'">'.s("Absent").'</dd>';

		$h .= '</dl>';

		return $h;

	}

	/**
	 * Les blocs qui suivent un poste ouvert, et que l'appareil qui le tient montre (SellingMarketDevice.showPoste()).
	 * Hors ligne, le bloc `data-market-device-offline` dit ce que devient la file. Le bloc
	 * `data-market-device-return-refused` garde le refus d'une fermeture, jusqu'à la suivante.
	 *
	 * Tant qu'une carte attend sur le TPE (Q4 A), le bloc `data-market-device-charging` retient le poste. Le serveur le
	 * montre pour l'envoi qu'il connait, à l'heure de l'envoi, avec les secondes qui restent au compte à rebours, après
	 * lesquelles l'appareil le retire de lui-même ; l'appareil le montre aussi pour celui qui n'a pas encore de réponse,
	 * et y écrit l'heure de la vente et le lien qui l'ouvre.
	 *
	 * Le bloc `data-market-device-terminal` dit au vendeur, avant qu'il ferme le poste, qu'une vente envoyée attend le
	 * prestataire du TPE et non le réseau (SellingMarketDeviceQueue.getChargeWaiting()) : la fermeture la fera passer à
	 * un administrateur. Une fois la fermeture demandée, il dit quand le poste se fermera, la fermeture bornant
	 * l'attente du prestataire (`TerminalUi::getReaderTimeout()`).
	 */
	protected function getPosteBlocks(MarketDevice $eMarketDevice): string {

		$h = '<div class="mt-2 hide" data-market-device-offline>';
			$h .= \main\DesignUi::getWeigh('warning', 'wifi-off', NULL, NULL, [
				['icon' => 'cloud-arrow-up', 'text' => s("La vente reste sur cet appareil et part dès que le réseau revient."), 'attributes' => ['data-market-device-plural' => 'one']],
				['icon' => 'cloud-arrow-up', 'text' => s("Les {value} ventes restent sur cet appareil et partent dès que le réseau revient.", ['value' => '<span data-market-device-count></span>']), 'attributes' => ['data-market-device-plural' => 'many']],
				['icon' => 'lock', 'text' => s("Le poste se ferme ensuite, de lui-même.")],
			], [s("Vous pouvez ranger l'appareil.")], NULL);
		$h .= '</div>';

		$h .= '<div class="util-block-danger mt-2 hide" data-market-device-return-refused>';
			$h .= '<h4>'.s("La fermeture de ce poste a été refusée").'</h4>';
			$h .= '<p data-market-device-return-reason="retry">'.s("Vous pouvez continuer à encaisser, puis fermer de nouveau le poste.").'</p>';
			$h .= '<p class="hide" data-market-device-return-reason="denied">'.AlertUi::getError('MarketDevice::returnDenied', []).'</p>';
		$h .= '</div>';

		$charging = ($eMarketDevice->notEmpty() and $eMarketDevice->isCharging());

		$h .= '<div class="util-block-info mt-2'.($charging ? '' : ' hide').'" data-market-device-charging'.($charging ? ' '.attr('data-market-device-charging-sent', $eMarketDevice['charging']['remaining']) : '').'>';
			$h .= '<h4>'.s("Une carte attend sur le TPE").'</h4>';
			$h .= '<p data-market-device-charging-text '.attr('data-market-device-label', self::getChargingLabel()).'>';
				if($charging) {
					$h .= self::getChargingSent($eMarketDevice['charging']['createdAt']);
				}
			$h .= '</p>';
			$h .= '<p class="hide" data-market-device-charging-link><a class="util-more" '.attr('data-market-device-label', s("Voir la vente de {time} ({amount})", ['time' => '{time}', 'amount' => '{amount}'])).'></a></p>';
		$h .= '</div>';

		$provider = \payment\TerminalUi::getName();

		$h .= '<div class="util-block-info mt-2 hide" data-market-device-terminal>';
			$h .= '<h4>'.s("Une vente attend {provider}", ['provider' => $provider]).'</h4>';
			$h .= '<p data-market-device-terminal-text '.attr('data-market-device-label', s("{provider} n'a pas dit si la carte de la vente de {time} ({amount}) est passée. Vous pouvez fermer le poste. Un administrateur l'ajoute au marché ou la laisse en dehors, dans la page Postes de caisse.", ['provider' => $provider, 'time' => '{time}', 'amount' => '{amount}'])).' '.attr('data-market-device-label-returning', s("{provider} n'a pas dit si la carte de la vente de {time} ({amount}) est passée. Le poste se ferme dès que {provider} répond, au plus tard {value} minutes après l'encaissement.", ['provider' => $provider, 'time' => '{time}', 'amount' => '{amount}', 'value' => \payment\TerminalUi::getReaderTimeout()])).'></p>';
		$h .= '</div>';

		$h .= $this->getDrafts(s("Le poste se ferme une fois ces ventes payées ou supprimées."), 'mt-2');

		return $h;

	}

	/**
	 * Le bloc des ventes refusées d'un poste ouvert, que l'appareil qui le tient remplit (SellingMarketDevice.showPoste()) :
	 * le panneau dès son rendu, la page Postes de caisse quand l'appareil y montre son poste (SellingMarketDevice.showOwn()).
	 *
	 * Le vendeur met de côté chaque vente refusée depuis la vente elle-même, où mène un lien par vente. Seules celles
	 * que le serveur a refusé aussi de mettre de côté retiennent le poste, qui ne se ferme plus que depuis les Réglages.
	 * Le texte ajoute la phrase de la mise de côté et celle des Réglages selon ce qui reste de chacune, pour qu'il reste vrai
	 * quand les deux sortes de ventes refusées se côtoient.
	 */
	protected function getPosteRefused(bool $panel): string {

		$h = '<div class="util-block-danger mt-2 hide" data-market-device-refused'.($panel ? ' onrender="SellingMarketDevice.showPoste(this)"' : '').'>';
			$h .= '<h4 data-market-device-refused-plural="one">'.s("Une vente de ce poste a été refusée").'</h4>';
			$h .= '<h4 data-market-device-refused-plural="many">'.s("{value} ventes de ce poste ont été refusées", ['value' => '<span data-market-device-refused-count></span>']).'</h4>';
			$h .= '<p>';
				$h .= '<span data-market-device-refused-text="one">'.s("Mettez-la de côté pour pouvoir fermer le poste.").' </span>';
				$h .= '<span data-market-device-refused-text="many">'.s("Mettez-les de côté pour pouvoir fermer le poste.").' </span>';
				$h .= '<span data-market-device-refused-text="mixed-one">'.s("Mettez de côté celle qui peut l'être.").' </span>';
				$h .= '<span data-market-device-refused-text="mixed-many">'.s("Mettez de côté celles qui peuvent l'être.").' </span>';
				$h .= s("Vous pouvez continuer à encaisser.");
				$h .= '<span data-market-device-refused-kept> '.s("Ce poste se ferme maintenant depuis la page Postes de caisse.").'</span>';
			$h .= '</p>';
			$h .= '<div data-market-device-refused-links></div>';
			$h .= '<template data-market-device-refused-link>';
				$h .= '<p><a class="util-more" data-market-device-open '.attr('data-market-device-label', s("Voir la vente de {time} ({amount})", ['time' => '{time}', 'amount' => '{amount}'])).' '.attr('data-market-device-label-kept', s("Voir la vente de {time} ({amount}), à refaire", ['time' => '{time}', 'amount' => '{amount}'])).'></a></p>';
			$h .= '</template>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les mêmes trois clés que la marque, qui nomment le poste dans le stockage de l'appareil, l'écran de la caisse
	 * où mène le panneau ouvert seul une fois son geste fait, et les messages du rendu impossible, que le panneau
	 * ouvert seul affiche sans la marque.
	 */
	protected function getPanelContext(Sale $eSaleMarket, \user\User $eUser): array {

		return [
			'data-structure' => $eSaleMarket['structure']['id'],
			'data-market' => $eSaleMarket['id'],
			'data-user' => $eUser['id'],
			'data-market-url' => SaleUi::urlMarketPage($eSaleMarket),
		] + $this->getReturnMessages();

	}

	/**
	 * Les ventes en cours de cet appareil qui retiennent son poste, que le serveur ne connait pas : l'appareil les
	 * liste, chacune nommée par son heure et son montant, comme la clôture en ligne liste les ventes à terminer
	 * (décision du 12/10). Une vente en cours sans montant ne retient rien. `$text` dit ce qui attend,
	 * `$class` l'écarte de ce qui le précède.
	 */
	public function getDrafts(string $text, string $class = ''): string {

		$h = '<div class="'.implode(' ', array_filter(['util-block-info', $class, 'hide'])).'" data-market-device-drafts onrender="SellingMarketDevice.showDrafts(this)">';
			$h .= '<h4 data-market-device-drafts-plural="one">'.s("Une vente en cours sur cet appareil").'</h4>';
			$h .= '<h4 data-market-device-drafts-plural="many">'.s("{value} ventes en cours sur cet appareil", ['value' => '<span data-market-device-drafts-count></span>']).'</h4>';
			$h .= '<p>'.$text.'</p>';
			$h .= '<div class="flex-buttons" data-market-device-drafts-links></div>';
			$h .= '<template data-market-device-drafts-link>';
				$h .= '<div><a class="btn" '.attr('data-market-device-label', s("Voir la vente de {time} ({amount})", ['time' => '{time}', 'amount' => '{amount}'])).'></a></div>';
			$h .= '</template>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que SellingMarketDevice affiche quand le poste ne se rend pas depuis cet appareil, lu sur la marque ou le
	 * panneau, ce que dit un geste vers le serveur qui attend le retour du réseau, et les ventes en cours que le poste
	 * fermé a emportées en s'effaçant (SellingMarketDevice.erasePoste()).
	 */
	protected function getReturnMessages(): array {

		return [
			'data-market-device-network' => AlertUi::getError('MarketDevice::network', []),
			'data-market-device-take-network' => AlertUi::getError('MarketDevice::takeNetwork', []),
			'data-market-device-blocked' => AlertUi::getError('MarketDevice::returnRefused', []),
			'data-market-device-kept' => AlertUi::getError('MarketDevice::returnKept', []),
			'data-market-device-drafts-refused' => AlertUi::getError('MarketDevice::returnDrafts', []),
			'data-market-device-seal' => AlertUi::getError('MarketDevice::returnSeal', []),
			'data-market-device-erased-one' => AlertUi::getError('MarketDevice::draftErased', []),
			'data-market-device-erased-many' => AlertUi::getError('MarketDevice::draftsErased', []),
			'data-market-device-erased-line' => AlertUi::getError('MarketDevice::draftsErasedLine', []),
		];

	}

	/**
	 * Le bloc du panneau de clôture : les postes que la clôture constatera. Chaque poste que la personne peut rendre
	 * se ferme d'ici, y compris après une coupure du drapeau. Seule la ligne du poste de cet appareil, qui porte « Cet
	 * appareil » et se ferme avec la clôture (SellingMarketDevice), reste sous drapeau. Un poste qui retient des ventes
	 * en cours (`draftsHeld`) ne se ferme pas d'ici, le serveur le refuserait (MarketDevice::returnDraftsHeld) : sa ligne
	 * les compte. La consigne de fermer les postes attend que l'appareil ait pris les ventes des autres
	 * (`$cMarketDeviceDraftHeld`, et `cMarketDeviceDraftOther` par poste).
	 */
	public function getClose(Sale $eSaleMarket, \Collection $cMarketDevice, \Collection $cUser, \Collection $cMarketDeviceDraftHeld): string {

		$devices = $cMarketDevice->count();
		$session = $eSaleMarket->acceptMarketDeviceSession();

		$h = '<h3>'.s("Postes de caisse ouverts").' '.\main\DesignUi::getCounter($devices).'</h3>';

		if($session) {

			if($cMarketDeviceDraftHeld->empty()) {
				$h .= $this->getCloseFor(new MarketDevice(), $this->getCloseInfo($devices, $cUser, FALSE), 'util-info');
			}

			foreach($cMarketDevice as $eMarketDevice) {
				if(
					$eMarketDevice['othersOpen'] > 0 and
					$eMarketDevice['cMarketDeviceDraftOther']->empty()
				) {
					$h .= $this->getCloseFor($eMarketDevice, $this->getCloseInfo($eMarketDevice['othersOpen'], $eMarketDevice['cUserOther'], TRUE), 'util-info');
				}
			}

		} else if($cMarketDeviceDraftHeld->empty()) {
			$h .= \main\DesignUi::getCallout('info', $this->getCloseInfo($devices, $cUser, FALSE));
		}

		// Le poste de cet appareil se ferme avec la clôture : SellingMarketDevice cache son bouton
		$h .= $this->getOpenTable(
			$eSaleMarket,
			$cMarketDevice,
			fn(MarketDevice $eMarketDevice) => $session ? $this->getThis() : '',
			fn(MarketDevice $eMarketDevice) => '',
			function(MarketDevice $eMarketDevice) {

				if($eMarketDevice['draftsHeld'] > 0) {
					return '<span class="util-annotation" data-market-device-not-this>'.p("{value} vente en cours", "{value} ventes en cours", $eMarketDevice['draftsHeld']).'</span>';
				}

				return ($eMarketDevice->assertReturn() and $eMarketDevice->isCharging() === FALSE) ? '<a '.$this->getReturnAttributes($eMarketDevice, 'close').' class="btn btn-sm btn-outline-secondary" data-market-device-not-this>'.s("Fermer").'</a>' : '';

			}
		);

		return $h;

	}

	/**
	 * La consigne de la clôture quand des postes restent ouverts. `$others` dit que l'appareil qui clôture tient
	 * lui-même un poste, qui se ferme avec la clôture : la consigne ne porte alors que sur les autres.
	 */
	protected function getCloseInfo(int $devices, \Collection $cUser, bool $others): string {

		if($cUser->empty()) {
			return $others ?
				p("Pour clôturer avec toutes les ventes, fermez d'abord l'autre poste de caisse sur son appareil.", "Pour clôturer avec toutes les ventes, fermez d'abord les autres postes de caisse sur leurs appareils.", $devices) :
				p("Pour clôturer avec toutes les ventes, fermez d'abord le poste de caisse ouvert sur son appareil.", "Pour clôturer avec toutes les ventes, fermez d'abord les postes de caisse ouverts sur leurs appareils.", $devices);
		}

		return p("Pour clôturer avec toutes les ventes, fermez d'abord le poste de caisse sur l'appareil {ofSellers}.", "Pour clôturer avec toutes les ventes, fermez d'abord les postes de caisse sur les appareils {ofSellers}.", $devices, ['ofSellers' => self::getOfSellers($cUser)]);

	}

	/**
	 * Les ventes restées en cours sur les postes de caisse, en tête du panneau de clôture, pour un appareil qui tient
	 * un poste (`$device`) ou n'en tient aucun.
	 *
	 * `$cMarketDeviceDraftHeld` retient la clôture (MarketDeviceDraftLib::getHeldByMarket()) : l'appareil ouvre chaque
	 * vente dans sa caisse, qui la lui transfère, que son poste se taise ou réponde (`origin=close`, MarketDeviceDraftUi::getRead()), et celui qui
	 * n'a pas de poste en ouvre un d'abord, une vente transférée n'arrivant que sur un poste.
	 *
	 * `$cMarketDeviceDraftSilent` garde son sort sur un poste muet (MarketDeviceDraftLib::getSilentByMarket()) : une
	 * vente qu'une carte SumUp a payée est enregistrée ici, par le gérant seul
	 * (MarketLib::recordFromMarketDeviceDraft()), les autres sont effacées avec la clôture. Les articles se lisent sur
	 * la copie de la vente, que son lien ouvre.
	 */
	public function getCloseDrafts(Sale $eSaleMarket, \Collection $cMarketDeviceDraftHeld, \Collection $cMarketDeviceDraftSilent, bool $device): string {

		$drafts = $cMarketDeviceDraftHeld->count() + $cMarketDeviceDraftSilent->count();

		if($drafts === 0) {
			return '';
		}

		$title = '<h3>'.s("Ventes restées sur les postes").' '.\main\DesignUi::getCounter($drafts).'</h3>';

		if($cMarketDeviceDraftHeld->empty()) {
			$h = $title;
		} else if($device) {
			$h = $title;
			$h .= \main\DesignUi::getCallout(
				'info',
				$cMarketDeviceDraftHeld->find(fn(MarketDeviceDraft $eMarketDeviceDraft) => $eMarketDeviceDraft['stale'] === FALSE)->empty() ?
					s("Transférez ces ventes sur cet appareil pour clôturer la caisse.") :
					s("Terminez ces ventes sur leur poste de caisse ou transférez-les sur cet appareil pour clôturer la caisse.")
			);
		} else {
			// Hors de la caisse sur appareil, celle-ci ne s'ouvre que par un chargement complet
			$h = \main\DesignUi::getTitle(NULL, $title, '<div><a href="'.SaleUi::urlMarketDevice($eSaleMarket).'" data-ajax-navigation="never" class="btn btn-primary">'.\Asset::icon('cash-register').' '.s("Ouvrir un poste de caisse").'</a></div>');
			$h .= \main\DesignUi::getCallout('info', s("Ouvrez un poste de caisse sur cet appareil pour y transférer ces ventes et clôturer la caisse."));
		}

		$h .= '<div class="stick-xs">';
			$h .= '<table class="tr-even td-vertical-align-middle mb-2">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="hide-xs-down">'.s("Vendeur").'</th>';
						$h .= '<th>'.s("Vente").'</th>';
						$h .= '<th class="hide-xs-down">'.s("Paiement").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

				foreach($cMarketDeviceDraftHeld as $eMarketDeviceDraft) {

					$articles = p("{value} article", "{value} articles", $eMarketDeviceDraft['articles']);
					$more = $eMarketDeviceDraft['customer']->empty() ? $articles : s("{customer}, {articles}", ['customer' => encode($eMarketDeviceDraft['customer']->getName()), 'articles' => $articles]);

					if($eMarketDeviceDraft['paid']) {
						$payment = s("Carte SumUp, réussie à {time}", ['time' => \util\DateUi::numeric($eMarketDeviceDraft['paidAt'], \util\DateUi::TIME_HOUR_MINUTE)]);
					} else {
						$payment = s("Aucun paiement");
					}

					if(
						$eMarketDeviceDraft['paid'] and
						$eSaleMarket->canManage()
					) {
						$action = $this->getCloseDraftRecord($eSaleMarket, $eMarketDeviceDraft);
					} else if($device) {
						$action = '<a href="'.MarketDeviceDraftUi::url($eSaleMarket, $eMarketDeviceDraft, 'close').'" class="btn btn-sm btn-outline-primary">'.s("Voir la vente").'</a>';
					} else {
						$action = '';
					}

					$h .= $this->getCloseDraft($eSaleMarket, $eMarketDeviceDraft, $eMarketDeviceDraft['stale'], $more, $payment, $action);

				}

				foreach($cMarketDeviceDraftSilent as $eMarketDeviceDraft) {

					if($eMarketDeviceDraft['recorded']) {
						$payment = s("Carte SumUp");
						$action = '<span class="badge badge-success">'.\Asset::icon('check-lg').' '.s("Enregistrée").'</span>';
					} else if($eMarketDeviceDraft['paid']) {
						$payment = s("Carte SumUp, réussie à {time}", ['time' => \util\DateUi::numeric($eMarketDeviceDraft['paidAt'], \util\DateUi::TIME_HOUR_MINUTE)]);
						$action = $eSaleMarket->canManage() ? $this->getCloseDraftRecord($eSaleMarket, $eMarketDeviceDraft) : '';
					} else {
						$payment = s("Aucun paiement");
						$action = '<span class="util-annotation">'.s("Effacée à la clôture").'</span>';
					}

					$h .= $this->getCloseDraft($eSaleMarket, $eMarketDeviceDraft, TRUE, p("{value} article", "{value} articles", $eMarketDeviceDraft['articles']), $payment, $action);

				}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getCloseDraftRecord(Sale $eSaleMarket, MarketDeviceDraft $eMarketDeviceDraft): string {
		return '<a data-ajax="/selling/market:doRecordDraft" post-id="'.$eSaleMarket['id'].'" post-draft="'.$eMarketDeviceDraft['id'].'" post-revision="'.$eMarketDeviceDraft['revision'].'" class="btn btn-sm btn-outline-primary">'.s("Enregistrer la vente").'</a>';
	}

	/**
	 * La ligne d'une vente restée sur un poste (getCloseDrafts()). `$stale` dit que son poste se tait, `$more` ce que
	 * la ligne dit de la vente sous son heure.
	 */
	protected function getCloseDraft(Sale $eSaleMarket, MarketDeviceDraft $eMarketDeviceDraft, bool $stale, string $more, string $payment, string $action): string {

		$eMarketDevice = $eMarketDeviceDraft['marketDevice'];
		$signaled = \util\DateUi::numeric($eMarketDevice['signaledAt'] ?? $eMarketDevice['createdAt'], \util\DateUi::TIME_HOUR_MINUTE);
		$seller = ($eMarketDevice['user']['status'] === \user\User::CLOSED) ? s("Compte fermé") : $eMarketDevice['user']->getName();
		$sale = s("Vente de {time}", ['time' => \util\DateUi::numeric($eMarketDeviceDraft['startedAt'], \util\DateUi::TIME_HOUR_MINUTE)]);

		$h = '<tr>';
			$h .= '<td class="hide-xs-down">'.$this->getSeller($eMarketDevice['user'], $stale ? '<div class="util-annotation">'.s("Sans réseau depuis {time}", ['time' => $signaled]).'</div>' : '').'</td>';
			$h .= '<td>';
				// Une vente enregistrée n'a plus de copie à lire : sa ligne n'est plus que la pierre tombale
				$h .= $eMarketDeviceDraft['recorded'] ? $sale : '<a href="'.MarketDeviceDraftUi::url($eSaleMarket, $eMarketDeviceDraft, 'close').'">'.$sale.'</a>';
				// Sur un téléphone, le vendeur et le paiement passent sous la vente, leurs colonnes n'y tenant pas
				$h .= '<div class="util-annotation hide-sm-up">'.($stale ? s("{seller}, sans réseau depuis {time}", ['seller' => $seller, 'time' => $signaled]) : $seller).'</div>';
				$h .= '<div class="util-annotation">'.$more.'</div>';
				$h .= '<div class="util-annotation hide-sm-up">'.$payment.'</div>';
			$h .= '</td>';
			$h .= '<td class="hide-xs-down">'.$payment.'</td>';
			$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($eMarketDeviceDraft['total']).'</td>';
			$h .= '<td class="td-min-content">'.$action.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La pesée de la clôture quand des postes restent ouverts, à la place de celle d'une clôture sans poste. Les postes
	 * se désignent par leurs vendeurs, sauf quand l'un d'eux a fermé son compte (MarketDeviceLib::nameSellers()).
	 * `$others` dit que l'appareil qui clôture tient lui-même un poste, qui se ferme avec la clôture après avoir envoyé
	 * ses ventes : la pesée ne porte alors que sur les autres. Les ventes que la clôture efface sur les postes qui se
	 * taisent (`$cMarketDeviceDraft`, getCloseDrafts()) ont chacune leur ligne ; une vente déjà enregistrée n'a plus
	 * rien à perdre. Une vente créée sans réseau n'est connue que de son appareil : aucune liste ne la nomme, et sa
	 * ligne vaut pour chaque poste laissé ouvert. Les lignes d'alerte `$alerts` (MarketUi::close()) ouvrent la liste.
	 */
	public function getCloseWeigh(int $devices, \Collection $cUser, bool $others, \Collection $cMarketDeviceDraft = new \Collection(), array $alerts = []): string {

		// Un poste se nomme par la personne qui le tient : « ce poste » se lirait comme celui de l'appareil qui clôture
		if($cUser->notEmpty()) {
			$ofSellers = ['ofSellers' => self::getOfSellers($cUser)];
			$title = p("Clôturer la caisse sans le poste de caisse {ofSellers}", "Clôturer la caisse sans les postes de caisse {ofSellers}", $devices, $ofSellers);
			$sending = p("<b>Les ventes que le poste de caisse {ofSellers} enverra</b> après la clôture seront mises de côté, hors des totaux du marché.", "<b>Les ventes que les postes de caisse {ofSellers} enverront</b> après la clôture seront mises de côté, hors des totaux du marché.", $devices, $ofSellers);
			$drafts = p("<b>Les ventes créées sans réseau</b> sur le poste de caisse {ofSellers}, que la caisse n'a pas reçues, seront perdues.", "<b>Les ventes créées sans réseau</b> sur les postes de caisse {ofSellers}, que la caisse n'a pas reçues, seront perdues.", $devices, $ofSellers);
			$missing = p("Les ventes encore sur l'appareil {ofSellers} ne sont pas dans le récapitulatif.", "Les ventes encore sur les appareils {ofSellers} ne sont pas dans le récapitulatif.", $devices, $ofSellers);
		} else if($others) {
			$title = p("Clôturer la caisse sans l'autre poste de caisse", "Clôturer la caisse sans les autres postes de caisse", $devices);
			$sending = p("<b>Les ventes que l'autre poste de caisse enverra</b> après la clôture seront mises de côté, hors des totaux du marché.", "<b>Les ventes que les autres postes de caisse enverront</b> après la clôture seront mises de côté, hors des totaux du marché.", $devices);
			$drafts = p("<b>Les ventes créées sans réseau</b> sur l'autre poste de caisse, que la caisse n'a pas reçues, seront perdues.", "<b>Les ventes créées sans réseau</b> sur les autres postes de caisse, que la caisse n'a pas reçues, seront perdues.", $devices);
			$missing = p("Les ventes encore sur l'appareil de l'autre poste de caisse ne sont pas dans le récapitulatif.", "Les ventes encore sur les appareils des autres postes de caisse ne sont pas dans le récapitulatif.", $devices);
		} else {
			$title = p("Clôturer la caisse sans le poste de caisse ouvert", "Clôturer la caisse sans les postes de caisse ouverts", $devices);
			$sending = p("<b>Les ventes que le poste de caisse ouvert enverra</b> après la clôture seront mises de côté, hors des totaux du marché.", "<b>Les ventes que les postes de caisse ouverts enverront</b> après la clôture seront mises de côté, hors des totaux du marché.", $devices);
			$drafts = p("<b>Les ventes créées sans réseau</b> sur le poste de caisse ouvert, que la caisse n'a pas reçues, seront perdues.", "<b>Les ventes créées sans réseau</b> sur les postes de caisse ouverts, que la caisse n'a pas reçues, seront perdues.", $devices);
			$missing = p("Les ventes encore sur l'appareil du poste de caisse ouvert ne sont pas dans le récapitulatif.", "Les ventes encore sur les appareils des postes de caisse ouverts ne sont pas dans le récapitulatif.", $devices);
		}

		$lines = [
			...$alerts,
			['icon' => 'phone', 'alert' => TRUE, 'text' => $sending]
		];

		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {

			if($eMarketDeviceDraft['recorded']) {
				continue;
			}

			$eUser = $eMarketDeviceDraft['marketDevice']['user'];
			$values = [
				'time' => \util\DateUi::numeric($eMarketDeviceDraft['startedAt'], \util\DateUi::TIME_HOUR_MINUTE),
				'device' => ($eUser['status'] === \user\User::CLOSED) ? s("d'un poste de caisse") : s("du poste de caisse {ofSeller}", ['ofSeller' => self::getOfSellers(new \Collection([$eUser]))])
			];

			$lines[] = ['icon' => 'trash', 'alert' => TRUE, 'text' => $eMarketDeviceDraft['paid'] ?
				s("<b>La vente en cours de {time}</b> {device} sera effacée si vous ne l'enregistrez pas, et sa carte ira aux cartes à vérifier.", $values) :
				s("<b>La vente en cours de {time}</b> {device}, sans paiement, sera effacée.", $values)];

		}

		$lines[] = ['icon' => 'trash', 'alert' => TRUE, 'text' => $drafts];

		$lines[] = ['icon' => 'basket', 'text' => s("<b>Les ventes</b> de la caisse ne pourront plus être modifiées.")];
		$lines[] = ['icon' => 'credit-card', 'text' => s("<b>Les moyens de paiement</b> des ventes ne pourront plus être modifiés.")];

		return \main\DesignUi::getWeigh(
			'danger',
			'lock',
			$title,
			$missing,
			$lines,
			[],
			FALSE
		);

	}

	/** Le bouton de la clôture qui laisse des postes ouverts, qui les nomme comme la pesée (getCloseWeigh()). */
	public function getCloseWithout(int $devices, \Collection $cUser, bool $others): string {

		if($cUser->empty()) {
			return $others ?
				p("Clôturer sans l'autre poste de caisse", "Clôturer sans les autres postes de caisse", $devices) :
				p("Clôturer sans le poste de caisse ouvert", "Clôturer sans les postes de caisse ouverts", $devices);
		}

		return p("Clôturer sans le poste de caisse {ofSellers}", "Clôturer sans les postes de caisse {ofSellers}", $devices, ['ofSellers' => self::getOfSellers($cUser)]);

	}

	/**
	 * Un bloc du panneau de clôture que l'appareil choisit d'après son poste, à la même lecture que la marque « Cet
	 * appareil » (SellingMarketDevice.showClose()) : celui de `$eMarketDevice` s'adresse à l'appareil qui tient ce
	 * poste, et celui d'un poste vide à l'appareil qui n'en tient aucun parmi eux, montré d'emblée.
	 */
	public function getCloseFor(MarketDevice $eMarketDevice, string $content, string $class = ''): string {

		$attributes = $this->getCloseForAttributes($eMarketDevice, $class);

		return '<div'.($attributes['class'] === '' ? '' : ' class="'.$attributes['class'].'"').' data-market-device-close-for="'.$attributes['data-market-device-close-for'].'">'.$content.'</div>';

	}

	/** Les attributs d'un bloc choisi par l'appareil (getCloseFor()), que le bouton de la clôture porte aussi. */
	public function getCloseForAttributes(MarketDevice $eMarketDevice, string $class = ''): array {

		return [
			'class' => implode(' ', array_filter([$class, $eMarketDevice->empty() ? '' : 'hide'])),
			'data-market-device-close-for' => $eMarketDevice->empty() ? '' : $eMarketDevice['id'],
		];

	}

	/**
	 * Le corps de la page Postes de caisse, qui ne porte que les postes et les ventes de ce marché. La page ne le pose
	 * que pour un marché qui a eu un poste, et ses trois blocs y restent même vides : une action en remplace un.
	 *
	 * Ses tables ne sont pas en .stick-xs : la caisse a sa propre marge, et la largeur d'écran que .stick-xs prend
	 * sous 576px déborderait de .market-main.
	 */
	public function getSection(Sale $eSaleMarket, \Collection $cMarketDeviceOpen, \Collection $cMarketDeviceSetAside, \Collection $cMarketDeviceEnded, int $ended, array $cardsToVerify): string {

		$h = '<div id="market-devices">';
			$h .= $this->getCards($cardsToVerify, TRUE);
			$h .= $this->getOpen($eSaleMarket, $cMarketDeviceOpen);
			$h .= $this->getSetAside($cMarketDeviceSetAside);
			$h .= $this->getEnded($eSaleMarket, $cMarketDeviceEnded, $ended, FALSE);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les postes de caisse ouverts. Le serveur ne sait pas lequel tient l'appareil qui lit la page : sous drapeau, il
	 * rend masqué le bloc de chaque poste (getPoste()), et l'appareil montre le sien au-dessus du tableau, qui ne garde
	 * plus que les autres sous le titre « Autres postes de caisse ouverts » (SellingMarketDevice.showOwn()).
	 */
	public function getOpen(Sale $eSaleMarket, \Collection $cMarketDevice): string {

		if($cMarketDevice->empty()) {

			$h = '<div id="market-devices-open">';
				$h .= '<h4 class="mt-3">'.s("Ouverts").'</h4>';
				$h .= '<p class="util-empty">'.s("Aucun poste de caisse ouvert.").'</p>';
			$h .= '</div>';

			return $h;

		}

		$session = $eSaleMarket->acceptMarketDeviceSession();

		// Le vendeur qui a pris un poste le ferme aussi d'ici, y compris après une coupure du drapeau
		$actions = (
			$eSaleMarket['structure']->canManage() or
			$cMarketDevice->find(fn(MarketDevice $eMarketDevice) => $eMarketDevice->assertReturn())->notEmpty()
		);

		$h = '<div id="market-devices-open"'.($session ? ' onrender="SellingMarketDevice.showOwn(this)"' : '').'>';

			if($session) {

				foreach($cMarketDevice as $eMarketDevice) {

					$h .= '<div class="hide" data-market-device-own="'.$eMarketDevice['id'].'">';
						$h .= \main\DesignUi::getTitle('h4', self::getDeviceTitle(), $actions ? $this->getOpenActions($eMarketDevice) : '', 'mt-3');
						$h .= ($eMarketDevice['closedAt'] === NULL) ? '' : '<div class="mb-1">'.$this->getNotClosed($eMarketDevice).'</div>';
						$h .= $this->getPoste($eMarketDevice['user'], $eMarketDevice);
						$h .= $this->getPosteBlocks($eMarketDevice);
						$h .= $this->getPosteRefused(FALSE);
					$h .= '</div>';

				}

			}

			$h .= '<h4 class="mt-3">';
				$h .= '<span data-market-device-others="0">'.s("Ouverts").'</span>';
				$h .= $session ? '<span class="hide" data-market-device-others="1">'.s("Autres postes de caisse ouverts").'</span>' : '';
				$h .= ' '.\main\DesignUi::getCounter($cMarketDevice->count(), attributes: ['data-market-device-others-count']);
			$h .= '</h4>';

			if($session) {
				$h .= '<p class="util-empty hide" data-market-device-others-none>'.s("Aucun autre poste de caisse ouvert.").'</p>';
			}

			$h .= $this->getOpenTable(
				$eSaleMarket,
				$cMarketDevice,
				fn(MarketDevice $eMarketDevice) => '',
				fn(MarketDevice $eMarketDevice) => ($eMarketDevice['closedAt'] === NULL) ? '' : $this->getNotClosed($eMarketDevice),
				fn(MarketDevice $eMarketDevice) => $actions ? $this->getOpenActions($eMarketDevice) : ''
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un poste resté ouvert à la clôture du marché, dit sur sa ligne du tableau comme dans le bloc de l'appareil qui le
	 * tient, qui la retire du tableau.
	 */
	protected function getNotClosed(MarketDevice $eMarketDevice): string {
		return '<div><span class="badge badge-warning">'.s("Poste non fermé").'</span></div><div class="util-annotation">'.$this->getMarketClosed($eMarketDevice).'</div>';
	}

	/**
	 * Le tableau des postes de caisse ouverts, sur la page Postes de caisse et au panneau de clôture. `$badge` suit le
	 * nom du vendeur sur sa ligne, `$more` ajoute sous lui ce que chaque écran dit d'un poste de caisse, `$action`
	 * remplit sa dernière cellule.
	 */
	protected function getOpenTable(Sale $eSaleMarket, \Collection $cMarketDevice, \Closure $badge, \Closure $more, \Closure $action): string {

		$h = '<div class="util-table util-table-even market-devices-table mb-2"'.($eSaleMarket->acceptMarketDeviceSession() ? ' onrender="SellingMarketDevice.showThis(this)"' : '').'>';
			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Vendeur").'</div>';
				$h .= '<div class="hide-xs-down">'.s("Ouvert").'</div>';
				$h .= '<div class="hide-xs-down">'.s("Dernier envoi").'</div>';
				$h .= '<div class="text-end">'.s("Ventes reçues").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			// Le marché est du jour : l'heure seule suffit
			foreach($cMarketDevice as $eMarketDevice) {

				$opened = \util\DateUi::numeric($eMarketDevice['createdAt'], \util\DateUi::TIME_HOUR_MINUTE);
				$sent = $eMarketDevice->hasSent() ? \util\DateUi::numeric($eMarketDevice['lastSeenAt'], \util\DateUi::TIME_HOUR_MINUTE) : NULL;

				// Sur un téléphone, les deux heures passent sous le vendeur, leurs colonnes n'y tenant pas
				$annotation = '<div class="util-annotation hide-sm-up">'.(($sent === NULL) ? s("Ouvert à {opened}", ['opened' => $opened]) : s("Ouvert à {opened}, dernier envoi à {sent}", ['opened' => $opened, 'sent' => $sent])).'</div>';

				$h .= '<div class="util-table-row" data-market-device-id="'.$eMarketDevice['id'].'">';
					$h .= '<div>'.$this->getSeller($eMarketDevice['user'], $annotation.$more($eMarketDevice), $badge($eMarketDevice)).'</div>';
					$h .= '<div class="hide-xs-down">'.$opened.'</div>';
					$h .= '<div class="hide-xs-down">'.($sent ?? '').'</div>';
					$h .= '<div class="text-end">'.$eMarketDevice['sales'].'</div>';
					$h .= '<div>'.$action($eMarketDevice).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getOpenActions(MarketDevice $eMarketDevice): string {

		$return = $eMarketDevice->assertReturn();
		$lost = $eMarketDevice->assertDeclareLost();

		if(
			$return === FALSE and
			$lost === FALSE
		) {
			return '';
		}

		$items = '';

		if($return) {
			if($eMarketDevice->isCharging()) {
				$items .= '<a class="dropdown-item disabled">';
					$items .= '<div class="util-item-label">'.s("Fermer le poste de caisse").'</div>';
					$items .= '<div class="util-item-more" data-market-device-charging-reason '.attr('data-market-device-label', s("Une carte attend sur le TPE.").' '.self::getChargingLabel()).'>'.AlertUi::getError('MarketDevice::returnCharging', [$eMarketDevice['charging']['createdAt']])().'</div>';
				$items .= '</a>';
			} else {
				$items .= '<a '.$this->getReturnAttributes($eMarketDevice, 'settings').' class="dropdown-item">'.s("Fermer le poste de caisse").'</a>';
			}
		}
		if($lost) {
			$items .= '<a data-ajax="/selling/marketDevice:doDeclareLost" post-id="'.$eMarketDevice['id'].'" data-confirm="'.s("Déclarer ce poste de caisse perdu ? Il ne compte plus parmi les postes ouverts. S'il revient, il pourra encore être fermé, et les ventes en cours non payées de son appareil seront perdues.").'" class="dropdown-item">'.s("Déclarer le poste de caisse perdu").'</a>';
		}

		return \main\DesignUi::getGear($items);

	}

	/**
	 * Fermer un poste depuis un autre écran que son appareil. La séquence est celle que l'écran affiche : une vente
	 * reçue depuis fait refuser le rendu. Sur l'appareil qui tient le poste, SellingMarketDevice reconnait l'id et le
	 * rend lui-même, ou le fait fermer par cette route quand seules des ventes gardées le retiennent, sans
	 * l'avertissement dans les deux cas.
	 */
	protected function getReturnAttributes(MarketDevice $eMarketDevice, string $origin): string {

		return 'data-ajax="/selling/marketDevice:doDeclareReturned" post-id="'.$eMarketDevice['id'].'" post-sequence="'.$eMarketDevice['sequence'].'" post-origin="'.$origin.'" data-market-device-return="'.$eMarketDevice['id'].'" data-confirm="'.s("Fermer ce poste de caisse ? Les ventes que son appareil enverrait encore seront mises de côté, hors des totaux du marché, et les administrateurs pourront les ajouter au marché. Les ventes créées sans réseau sur son appareil, que la caisse n'a pas reçues, seront perdues.").'"';

	}

	/** La marque que SellingMarketDevice::showThis() montre sur la ligne du poste de cet appareil, à la suite du nom du vendeur. */
	protected function getThis(): string {
		return '<span class="hide" data-market-device-this><span class="badge badge-neutral">'.s("Cet appareil").'</span></span>';
	}

	/**
	 * Les cartes à vérifier du marché (MarketDeviceLib::getCardsToVerify()), au panneau de clôture ou dans les
	 * Réglages, où le gérant les marque comme vérifiées. Le vendeur, l'heure, le constat et le montant, jamais une
	 * donnée du client. Dans les Réglages, le bloc garde sa place vide, que la vérification d'une carte remplace.
	 */
	public function getCards(array $cardsToVerify, bool $settings): string {

		$h = $settings ? '<div id="market-devices-verify">' : '';

		if($cardsToVerify['count'] > 0) {

			$title = s("Cartes à vérifier").' '.\main\DesignUi::getCounter($cardsToVerify['count']);

			$h .= $settings ? '<h4 class="mt-3">'.$title.'</h4>' : '<h3>'.$title.'</h3>';
			$h .= \main\DesignUi::getCallout('info', $this->getCardsInfo($cardsToVerify['count'], $cardsToVerify['uncertain'], $cardsToVerify['substitutes'], $settings));

			$h .= $settings ? '' : '<div class="stick-xs">';

			$h .= '<table class="tr-even td-vertical-align-middle mb-2">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Vendeur").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Heure").'</th>';
						$h .= '<th class="hide-xs-down">'.s("Constat").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						if($settings) {
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($cardsToVerify['cards'] as $card) {

						if($card['uncertain']) {
							$finding = s("Peut-être encaissée au TPE, sans vente");
						} else if($card['setAside']) {
							$finding = s("Encaissée au TPE, sa vente est mise de côté");
						} else {
							$finding = s("Encaissée au TPE, sans vente");
						}

						$h .= $this->getCard($card['user'], $card['createdAt'], $finding, $card['amount'], $settings ? \payment\TerminalUi::getCardActions($card) : NULL);

					}

					foreach($cardsToVerify['cMarketDeviceSetAside'] as $eMarketDeviceSetAside) {

						// La ligne s'en va quand sa vente est écartée, depuis la liste des ventes mises de côté : elle n'a pas de roue
						$h .= $this->getCard($eMarketDeviceSetAside['user'], $eMarketDeviceSetAside['createdAt'], s("Comptée par deux ventes"), $eMarketDeviceSetAside['amount'], $settings ? '' : NULL);

					}

				$h .= '</tbody>';
			$h .= '</table>';

			$h .= $settings ? '' : '</div>';

		}

		$h .= $settings ? '</div>' : '';

		return $h;

	}

	/**
	 * Le constat des cartes à vérifier suit leur nature : encaissées, peut-être encaissées (`UNCERTAIN`), ou les deux.
	 * Une carte peut-être encaissée n'est jamais comptée par une vente, l'appareil la tenant pour non encaissée. Le
	 * gérant rattache une carte encaissée à la vente mise de côté qu'elle a payée quand il y en a une (`$substitutes`).
	 */
	protected function getCardsInfo(int $cards, int $uncertain, int $substitutes, bool $settings): string {

		if(
			$uncertain === 0 and
			$substitutes > 0 and
			$settings
		) {
			return p("Le TPE a encaissé cette carte, mais aucune vente du marché ne lui correspond, ou deux ventes la comptent. Remboursez-la sur le TPE, enregistrez la vente qui lui manque, ou rattachez-la à la vente mise de côté qu'elle a payée.", "Le TPE a encaissé ces cartes, mais aucune vente du marché ne leur correspond, ou deux ventes en comptent une. Remboursez chacune sur le TPE, enregistrez la vente qui lui manque, ou rattachez-la à la vente mise de côté qu'elle a payée.", $cards);
		}

		if($uncertain === 0) {
			return $settings ?
				p("Le TPE a encaissé cette carte, mais aucune vente du marché ne lui correspond, ou deux ventes la comptent. Remboursez-la sur le TPE ou enregistrez la vente qui lui manque.", "Le TPE a encaissé ces cartes, mais aucune vente du marché ne leur correspond, ou deux ventes en comptent une. Remboursez chacune sur le TPE ou enregistrez la vente qui lui manque.", $cards) :
				p("Le TPE a encaissé cette carte, mais aucune vente du marché ne lui correspond, ou deux ventes la comptent. Un administrateur la rapproche depuis la page Postes de caisse.", "Le TPE a encaissé ces cartes, mais aucune vente du marché ne leur correspond, ou deux ventes en comptent une. Un administrateur les rapproche depuis la page Postes de caisse.", $cards);
		}

		if($uncertain === $cards) {
			return $settings ?
				p("Le TPE a peut-être encaissé cette carte, et aucune vente du marché ne lui correspond. Cherchez le paiement dans votre compte SumUp. Si vous le retrouvez, remboursez-le sur le TPE ou enregistrez la vente qui lui manque. Sinon, marquez la carte comme vérifiée.", "Le TPE a peut-être encaissé ces cartes, et aucune vente du marché ne leur correspond. Cherchez chaque paiement dans votre compte SumUp. Si vous le retrouvez, remboursez-le sur le TPE ou enregistrez la vente qui lui manque. Sinon, marquez la carte comme vérifiée.", $cards) :
				p("Le TPE a peut-être encaissé cette carte, et aucune vente du marché ne lui correspond. Un administrateur la rapproche depuis la page Postes de caisse.", "Le TPE a peut-être encaissé ces cartes, et aucune vente du marché ne leur correspond. Un administrateur les rapproche depuis la page Postes de caisse.", $cards);
		}

		// Un mélange compte au moins une carte encaissée et une carte peut-être encaissée : il n'a pas de singulier
		return $settings ?
			s("Aucune vente du marché ne correspond à ces cartes, ou deux ventes en comptent une. Remboursez chacune sur le TPE ou enregistrez la vente qui lui manque. Pour une carte peut-être encaissée, cherchez d'abord le paiement dans votre compte SumUp, et marquez-la comme vérifiée si vous ne le retrouvez pas.") :
			s("Aucune vente du marché ne correspond à ces cartes, ou deux ventes en comptent une. Un administrateur les rapproche depuis la page Postes de caisse.");

	}

	/**
	 * Une ligne des cartes à vérifier, avec la cellule de sa roue sauf au panneau de clôture (`$actions` NULL). À 360 px,
	 * le constat passe sous le vendeur plutôt que de disparaître.
	 */
	protected function getCard(\user\User $eUser, string $date, string $finding, ?float $amount, ?string $actions): string {

		$h = '<tr>';
			$h .= '<td>';
				$h .= $this->getSeller($eUser);
				$h .= '<div class="util-annotation hide-sm-up">'.$finding.'</div>';
			$h .= '</td>';
			$h .= '<td class="hide-sm-down td-min-content">'.$this->getDate($date).'</td>';
			$h .= '<td class="hide-xs-down">'.$finding.'</td>';
			$h .= '<td class="text-end td-min-content">'.($amount === NULL ? '-' : \util\TextUi::money($amount)).'</td>';

			// Une ligne sans geste garde la place de la roue, sans quoi elle serait plus basse que ses voisines
			if($actions !== NULL) {
				$h .= '<td class="td-min-content">'.($actions === '' ? \main\DesignUi::getGearPlaceholder() : $actions).'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	/** Les ventes mises de côté, que seul un gérant reçoit : la page ne les charge pas pour un autre. */
	public function getSetAside(\Collection $cMarketDeviceSetAside): string {

		$h = '<div id="market-devices-set-aside">';

		if($cMarketDeviceSetAside->notEmpty()) {

			$h .= '<h4 class="mt-3">'.s("Ventes mises de côté").' '.\main\DesignUi::getCounter($cMarketDeviceSetAside->count()).'</h4>';

			$h .= '<table class="tr-even td-vertical-align-middle mb-2">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Vendeur").'</th>';
						$h .= '<th>'.s("Reçue").'</th>';
						$h .= '<th class="hide-xs-down">'.s("Motif").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

						$reason = MarketDeviceSetAsideUi::p('reason')->values[$eMarketDeviceSetAside['reason']];

						$second = NULL;

						// La tablette a renvoyé une vente que le panneau de clôture avait déjà enregistrée depuis sa copie
						// (MarketLib::recordFromMarketDeviceDraft()) : la ligne le dit, le gérant n'a plus qu'à l'écarter
						if($eMarketDeviceSetAside['recordedAtClose']) {
							$second = s("Déjà enregistrée à la clôture, vente de {time}", ['time' => \util\DateUi::numeric($eMarketDeviceSetAside['eSaleTaken']['soldAt'], \util\DateUi::TIME_HOUR_MINUTE)]);
						} else if($eMarketDeviceSetAside['reason'] === MarketDeviceSetAside::CARD_UNREADABLE) {
							// Que SumUp n'ait pas répondu ne dit rien de la carte, et la seconde ligne le dit au gérant, qui ne fait
							// pas payer le client une seconde fois. Une carte sans identifiant ne sera jamais relue, et la ligne le dit
							// sans qu'il faille ouvrir la roue
							if($eMarketDeviceSetAside['checkoutLost']) {
								$second = s("SumUp ne pourra jamais dire si la carte est passée");
							} else {
								$second = s("On ne sait pas si la carte est passée");
							}
						} else if(
							$eMarketDeviceSetAside->isDeclared() and
							$eMarketDeviceSetAside['marketDevice']->notEmpty()
						) {
							// Une vente déclarée sans sceau ne se reconnait qu'à son motif, avec l'heure d'ouverture du poste que le
							// serveur connait encore
							$second = s("Poste ouvert à {time}", ['time' => \util\DateUi::numeric($eMarketDeviceSetAside['marketDevice']['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)]);
						}

						// Sur un téléphone, le motif d'une ligne qui en dit plus, comme celui d'une vente déclarée, passe sous le
						// vendeur, sa colonne n'y tenant pas
						if(
							$second !== NULL or
							$eMarketDeviceSetAside->isDeclared()
						) {

							$annotation = '<div class="util-annotation hide-sm-up">'.$reason.'</div>';

							if($second !== NULL) {
								$annotation .= '<div class="util-annotation hide-sm-up">'.$second.'</div>';
								$reason .= '<div class="util-annotation">'.$second.'</div>';
							}

							$seller = $this->getSeller($eMarketDeviceSetAside['user'], $annotation);

						} else {
							$seller = $this->getSeller($eMarketDeviceSetAside['user']);
						}

						$h .= '<tr>';
							$h .= '<td>'.$seller.'</td>';
							$h .= '<td class="td-min-content">'.$this->getDate($eMarketDeviceSetAside['createdAt']).'</td>';
							$h .= '<td class="hide-xs-down">'.$reason.'</td>';
							$h .= '<td class="text-end td-min-content">'.($eMarketDeviceSetAside['amount'] === NULL ? '-' : \util\TextUi::money($eMarketDeviceSetAside['amount'])).'</td>';
							$h .= '<td class="td-min-content">'.$this->getSetAsideActions($eMarketDeviceSetAside).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		}

		$h .= '</div>';

		return $h;

	}

	protected function getSetAsideActions(MarketDeviceSetAside $eMarketDeviceSetAside): string {

		$received = $this->getDate($eMarketDeviceSetAside['createdAt']);

		if($eMarketDeviceSetAside['amount'] === NULL) {
			$confirm = s("Laisser hors du marché la vente reçue le {date} ?", ['date' => $received]);
		} else {
			$confirm = s("Laisser hors du marché la vente de {amount} reçue le {date} ?", ['amount' => \util\TextUi::money($eMarketDeviceSetAside['amount']), 'date' => $received]);
		}

		// Un avoir ne se ressaisit pas : une vente négative serait refusée
		if($eMarketDeviceSetAside->isCorrection()) {
			$confirm .= ' '.s("Elle ne comptera dans aucun marché.");
		} else {
			$confirm .= ' '.s("Elle ne comptera dans aucun marché. Pour qu'elle compte, ressaisissez-la sur un marché en vente.");
		}

		$items = '';

		// Une carte déjà comptée refuse la reprise au clic (MarketDeviceSetAside::resumeCheckoutTaken), et une carte que
		// SumUp ne rendra jamais refuse la reprise comme le rattachement : l'écran le montre dès l'affichage
		$resume = (
			$eMarketDeviceSetAside->assertResume() and
			$eMarketDeviceSetAside['eSaleTaken']->empty() and
			$eMarketDeviceSetAside['checkoutLost'] === FALSE
		);

		// Une vente dont SumUp n'a rien dit se reprend sur sa carte ou en la rattachant à une carte libre du poste : les
		// deux gestes se proposent ensemble, et le rattachement se refuse au clic tant que SumUp ne dit pas sa carte
		// échouée (MarketDeviceSetAside::resumeCheckoutSealedUnreadable)
		if($resume) {
			$items .= '<a data-ajax="/selling/marketDevice:doResume" post-id="'.$eMarketDeviceSetAside['id'].'" class="dropdown-item">'.s("Ajouter la vente au marché").'</a>';
		}

		if(
			$eMarketDeviceSetAside->assertResumeWithCheckouts() and
			$eMarketDeviceSetAside['checkoutLost'] === FALSE and
			$eMarketDeviceSetAside['cardsSubstitute'] !== []
		) {
			$items .= $this->getSetAsideSubstitutes($eMarketDeviceSetAside);
		} else if($resume === FALSE) {

			$items .= '<a class="dropdown-item disabled">';
				$items .= '<div class="util-item-label">'.s("Ajouter la vente au marché").'</div>';

				if(
					$eMarketDeviceSetAside->assertResumeWithCheckouts() and
					$eMarketDeviceSetAside['checkoutLost'] === FALSE and
					$eMarketDeviceSetAside['cardSealed'] !== NULL
				) {
					$items .= '<div class="util-item-more">'.s("Aucune carte de {amount} encaissée sur ce poste n'est sans vente.", ['amount' => \util\TextUi::money($eMarketDeviceSetAside['cardSealed']['amount'])]).'</div>';
				} else {
					$items .= '<div class="util-item-more">'.MarketDeviceSetAsideUi::getResumeRefused($eMarketDeviceSetAside).'</div>';
				}

			$items .= '</a>';

		}

		if($eMarketDeviceSetAside->assertDismiss()) {
			$items .= '<a data-ajax="/selling/marketDevice:doDismiss" post-id="'.$eMarketDeviceSetAside['id'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.s("Laisser la vente hors du marché").'</a>';
		}

		return \main\DesignUi::getGear($items);

	}

	/**
	 * Une entrée par carte libre du poste qui peut remplacer la carte que la vente a scellée sans être payée, que le
	 * gérant choisit quand il y en a plusieurs (lot carte-libre). Tant que le poste peut encore envoyer la vente que
	 * paie la carte, l'entrée attend qu'il soit rendu.
	 */
	protected function getSetAsideSubstitutes(MarketDeviceSetAside $eMarketDeviceSetAside): string {

		$items = '';

		foreach($eMarketDeviceSetAside['cardsSubstitute'] as $card) {

			$label = s("Rattacher à la carte du {date}", ['date' => $this->getDate($card['createdAt'])]);

			if($eMarketDeviceSetAside['queueOpen']) {

				$items .= '<a class="dropdown-item disabled">';
					$items .= '<div class="util-item-label">'.$label.'</div>';
					$items .= '<div class="util-item-more">'.s("Le poste peut encore envoyer la vente que paie cette carte. Rattachez-la une fois le poste rendu.").'</div>';
				$items .= '</a>';

			} else {

				$confirm = s("Rattacher la vente de {amount} à la carte encaissée le {date} ? La vente entrera dans les totaux du marché, et la carte quittera les cartes à vérifier.", [
					'amount' => \util\TextUi::money($eMarketDeviceSetAside['amount']),
					'date' => $this->getDate($card['createdAt'])
				]);

				$items .= '<a data-ajax="/selling/marketDevice:doResumeWithCheckout" post-id="'.$eMarketDeviceSetAside['id'].'" post-checkout="'.$card['id'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.$label.'</a>';

			}

		}

		return $items;

	}

	/**
	 * Les postes fermés ou déclarés perdus depuis 30 jours, repliés. Le repli ne montre d'abord que les premiers, et
	 * « Afficher les N autres » le remplace par la liste entière, ouverte.
	 */
	public function getEnded(Sale $eSaleMarket, \Collection $cMarketDevice, int $ended, bool $open): string {

		$h = '<div id="market-devices-ended">';

		if($ended > 0) {

			$table = '<table class="tr-even td-vertical-align-middle mb-2">';
				$table .= '<thead>';
					$table .= '<tr>';
						$table .= '<th>'.s("Vendeur").'</th>';
						$table .= '<th class="hide-sm-down">'.s("Ouvert").'</th>';
						$table .= '<th>'.s("Fin").'</th>';
						$table .= '<th class="text-end hide-xs-down">'.s("Ventes reçues").'</th>';
					$table .= '</tr>';
				$table .= '</thead>';
				$table .= '<tbody>';

					foreach($cMarketDevice as $eMarketDevice) {

						$table .= '<tr>';
							$table .= '<td>'.$this->getSeller($eMarketDevice['user']).'</td>';
							$table .= '<td class="hide-sm-down td-min-content">'.$this->getDate($eMarketDevice['createdAt']).'</td>';
							$table .= '<td>'.$this->getEnd($eMarketDevice).'</td>';
							$table .= '<td class="text-end hide-xs-down td-min-content">'.$eMarketDevice['sales'].'</td>';
						$table .= '</tr>';

					}

				$table .= '</tbody>';
			$table .= '</table>';

			$more = $ended - $cMarketDevice->count();

			if($more > 0) {
				$table .= '<a data-ajax="/selling/marketDevice:ended?market='.$eSaleMarket['id'].'" data-ajax-method="get" class="btn btn-outline-secondary btn-sm">'.p("Afficher l'autre", "Afficher les {value} autres", $more).'</a>';
			}

			$h .= \main\DesignUi::getFold('<h4>'.\main\DesignUi::getFoldHead('<span>'.s("Fermés et perdus des 30 derniers jours").'</span>'.\main\DesignUi::getCounter($ended)).'</h4>', $table, $open, 'mt-3');

		}

		$h .= '</div>';

		return $h;

	}

	protected function getEnd(MarketDevice $eMarketDevice): string {

		if($eMarketDevice->isOpen()) {
			return $this->getDate($eMarketDevice['lostAt']).' <span class="badge badge-danger">'.s("Perdu").'</span>';
		}

		$h = $this->getDate($eMarketDevice['returnedAt']);

		if($eMarketDevice['lostAt'] !== NULL) {
			$h .= '<div class="util-annotation">'.s("Déclaré perdu le {date}", ['date' => $this->getDate($eMarketDevice['lostAt'])]).'</div>';
		}

		return $h;

	}

	protected function getMarketClosed(MarketDevice $eMarketDevice): string {

		// La clôture de nuit n'a pas d'auteur (MarketLib::closeExpired())
		if($eMarketDevice['closedBy']->empty()) {
			return s("Marché clôturé automatiquement la nuit du {date}", ['date' => \util\DateUi::numeric($eMarketDevice['closedNight'], \util\DateUi::DAY_MONTH)]);
		}

		return s("Marché clôturé par {user} le {date}", ['user' => $eMarketDevice['closedBy']->getName(), 'date' => $this->getDate($eMarketDevice['closedAt'])]);

	}

	/**
	 * Le vendeur d'un poste, et sous son nom les mentions `$more` de la ligne, alignées sur lui et non sur sa vignette.
	 * Un compte fermé ne se nomme plus, comme dans les phrases de la clôture (MarketDeviceLib::nameSellers()).
	 */
	protected function getSeller(\user\User $eUser, string $more = '', string $badge = ''): string {

		$h = '<div class="flex-align-center">';

			if($eUser['status'] === \user\User::CLOSED) {
				$h .= \user\UserUi::getVignette(new \user\User(), '1.5rem');
				$name = '<span class="color-muted">'.s("Compte fermé").'</span>';
			} else {
				$h .= \user\UserUi::getVignette($eUser, '1.5rem');
				$name = '<span>'.$eUser->getName().'</span>';
			}

			if($badge !== '') {
				$name = '<div class="market-devices-seller-name">'.$name.$badge.'</div>';
			}

			$h .= ($more === '') ? $name : '<div class="market-devices-seller-text">'.$name.$more.'</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getDate(string $date): string {

		return s("{date} à {time}", [
			'date' => \util\DateUi::numeric($date, \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::numeric($date, \util\DateUi::TIME_HOUR_MINUTE)
		]);

	}

}
?>
