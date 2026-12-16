<?php
namespace util;

/**
 * Facilitates CURL requests for HTTP/HTTPs
 */
class CurlLib {

	/**
	 * Failures where the remote server did not answer, which nothing on our side can fix
	 */
	const NETWORK_ERRORS = [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEOUTED, CURLE_SSL_CONNECT_ERROR, CURLE_GOT_NOTHING, CURLE_SEND_ERROR, CURLE_RECV_ERROR];

	/**
	 * Among them, those that fail before the first byte of the request is sent: the request can be sent
	 * again, even a POST, since the remote server never received it
	 */
	const UNSENT_ERRORS = [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR];

	/**
	 * Info for last CURL request
	 *
	 * @var array
	 */
	protected ?array $infos = NULL;

	/**
	 * When set, every request is refused, for a process that must not reach anything outside
	 */
	private static bool $locked = FALSE;

	/**
	 * When set, every request is refused until the process ends: the lock of an installation that must
	 * reach no third party. Kept apart from $locked, which a test or a script sets and lifts.
	 */
	private static bool $sealed = FALSE;

	/**
	 * When set, a GET request reaches the URL exactly as given, without the trailing `?` that the
	 * parameters otherwise bring: a request that must name a page as it is written (aid\WatchLib).
	 * An instance setting, so that another request of the same process keeps its URL.
	 */
	private bool $urlAsIs = FALSE;

	public static function setLocked(bool $locked): void {
		self::$locked = $locked;
	}

	/**
	 * Nothing lifts a seal: no code loaded afterwards can reopen an installation that was cut off
	 */
	public static function seal(): void {
		self::$sealed = TRUE;
	}

	public static function isSealed(): bool {
		return self::$sealed;
	}

	public function setUrlAsIs(bool $urlAsIs): void {
		$this->urlAsIs = $urlAsIs;
	}

	/**
	 * Execute an HTTP request using CURL
	 *
	 */
	public function exec(string $url, $params, string $mode = 'GET', array $options = []) {

		self::refuseSealed($url);

		if(self::$locked) {
			throw new \Exception('HTTP requests are locked, '.parse_url($url, PHP_URL_HOST).' cannot be reached');
		}

		$curl = $this->prepare($url, $params, $mode, $options);

		$content = curl_exec($curl);

		$this->infos = [
			'httpCode' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE),
			'headerSize' => curl_getinfo($curl, CURLINFO_HEADER_SIZE),
			'headerOut' => curl_getinfo($curl, CURLINFO_HEADER_OUT),
			'redirectUrl' => curl_getinfo($curl, CURLINFO_REDIRECT_URL),
			'contentType' => curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
			'primaryIp' => curl_getinfo($curl, CURLINFO_PRIMARY_IP)
		];

		$errno = curl_errno($curl);

		if($errno !== 0) {
			throw new CurlException(curl_error($curl), $errno);
		}

		return $content;

	}

	/**
	 * A sealed process logs the refusal and throws it as a connection failure, which the callers that
	 * read isNetwork() and isUnsent() already handle. Only the host is named: the path and the
	 * parameters of a URL may carry a token.
	 */
	private static function refuseSealed(string $url): void {

		if(self::$sealed === FALSE) {
			return;
		}

		$host = parse_url($url, PHP_URL_HOST);

		$message = 'HTTP requests are sealed'.(is_string($host) ? ', '.$host.' cannot be reached' : '');

		error_log($message);

		throw new CurlSealedException($message, CURLE_COULDNT_CONNECT);

	}

	/**
	 * Get infos for the last CURL request
	 */
	public function getLastInfos(): ?array {
		return $this->infos;
	}

	/**
	 * Whether a network failure lies at the origin of an exception, through the exceptions that wrapped it
	 */
	public static function isNetworkError(\Throwable $throwable): bool {

		for($current = $throwable; $current !== NULL; $current = $current->getPrevious()) {
			if($current instanceof CurlException and $current->isNetwork()) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Prepare a CURL query
	 *
	 */
	protected function prepare(string $url, $params, $mode, array $options) {

		// Read again where the handle is created: a subclass that overrides exec() still goes through here
		self::refuseSealed($url);

		$curl = curl_init();

		if($mode === 'POST') {

			if(is_array($params)) {
				foreach($params as $value) {
					if(is_array($value) or (is_string($value) and substr($value, 0, 1) === '@')) {
						$params = http_build_query($params);
						break;
					}
				}
			}

			// libcurl envoie un tableau plat en multipart/form-data, quel que soit l'en-tête posé : une API
			// qui exige de l'urlencoded reçoit une chaîne, le http_build_query() fait par l'appelant.
			curl_setopt_array($curl, [
				CURLOPT_POST => TRUE,
				CURLOPT_POSTFIELDS => $params
			]);

		} else if($mode === 'DELETE') {

			curl_setopt_array($curl, [
				CURLOPT_CUSTOMREQUEST => 'DELETE',
			]);

		} else {
			$url = $this->buildUrl($url, $params);
		}

		curl_setopt_array($curl, $options + [
			CURLOPT_URL => $url,
			CURLOPT_HEADER => FALSE,
			CURLOPT_RETURNTRANSFER => TRUE,
			CURLOPT_REFERER => \Lime::getUrl().'/',
			CURLOPT_TIMEOUT => 30,
			CURLOPT_CONNECTTIMEOUT => 30,
			CURLOPT_FOLLOWLOCATION => TRUE,
			CURLOPT_FAILONERROR => FALSE
		]);

		return $curl;

	}

	/**
	 * The URL of a GET request, with its parameters
	 */
	protected function buildUrl(string $url, $params): string {

		if($this->urlAsIs) {

			if($params !== [] and $params !== '' and $params !== NULL) {
				throw new \Exception('A URL sent as is carries no parameter');
			}

			return $url;

		}

		return $url.(strpos($url, '?') === FALSE ? '?' : '&').(is_array($params) ? http_build_query($params) : $params);

	}

}

/**
 * A request that CURL could not carry out, the CURL error number as code
 */
class CurlException extends \Exception {

	public function isNetwork(): bool {
		return in_array($this->getCode(), CurlLib::NETWORK_ERRORS);
	}

	public function isUnsent(): bool {
		return in_array($this->getCode(), CurlLib::UNSENT_ERRORS);
	}

}

/**
 * A request refused before CURL was asked anything, by a sealed process
 */
class CurlSealedException extends CurlException {

}
?>
