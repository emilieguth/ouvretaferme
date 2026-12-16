<?php
/**
 * Action once the page has been created
 */
abstract class Action extends \Exception {

	const JSON = 'application/json; charset=utf-8';
	const HTML = 'text/html; charset=utf-8';
	const CSV = 'application/csv; charset=utf-8';

	/**
	 * Enable/disable Gzip compression
	 */
	protected bool $gzip = FALSE;

	/**
	 * Content type
	 */
	protected ?string $contentType = NULL;

	/**
	 * Content disposition
	 */
	protected ?string $contentDisposition = NULL;

	/**
	 * Exit code of the command line, once the action has run
	 */
	protected ?int $exitCode = NULL;

	/**
	 * Count executed actions
	 */
	private static int $count = 0;

	/**
	 * Execute the action
	 */
	abstract public function run();

	/**
	 * New action ran
	 */
	public static function newRun(): void {
		self::$count++;
	}

	/**
	 * Count ran actions
	 */
	public static function ran(): int {
		return self::$count;
	}

	/**
	 * Enable/disable gzip compression
	 *
	 * @param bool $gzip
	 */
	public function setGzip($gzip): void {
		$this->gzip = (bool)$gzip;
	}

	/**
	 * Change HTTP status code
	 *
	 * @param int $code New code
	 */
	public function setStatusCode(int $code): string {

		$header = $this->getHeaderCode($code);
		header('HTTP/1.0 '.$header);

		return $header;

	}

	public function getHeaderCode(int $code): string {

		return match($code) {
			200 => '200 OK',
			201 => '201 Created',
			202 => '202 Accepted',
			301 => '301 Moved Permanently',
			302 => '302 Moved Temporarily',
			304 => '304 Not Modified',
			400 => '400 Bad Request',
			401 => '401 Unauthorized',
			403 => '403 Forbidden',
			404 => '404 Not Found',
			405 => '405 Method Not Allowed',
			408 => '408 Request Timeout',
			409 => '409 Conflict',
			410 => '410 Gone',
			412 => '412 Precondition Failed',
			413 => '413 Content Too Large',
			429 => '429 Too Many Requests',
			500 => '500 Internal Server Error',
			501 => '501 Not Implemented',
			502 => '502 Bad Gateway',
			503 => '503 Service Unavailable',
			default => throw new Exception('Unknown HTTP code '.$code)
		};

	}

	/**
	 * Change the exit code of the command line
	 *
	 * @param int $code New code
	 */
	public function setExitCode(int $code): void {
		$this->exitCode = $code;
	}

	public function getExitCode(): ?int {
		return $this->exitCode;
	}

	/**
	 * Change the current content type
	 *
	 * @param string $contentType
	 */
	public function setContentType(string $contentType) {
		$this->contentType = $contentType;
	}

	/**
	 * Checks if a content type has been set
	 *
	 * @return bool
	 */
	public function hasContentType() {
		return $this->contentType !== NULL;
	}

	/**
	 * Get the current content type
	 *
	 * @param string
	 */
	public function getContentType(): string {

		if($this->contentType === NULL) {

			switch(Route::getRequestedWith()) {

				case 'http' :
				case 'cli' :
					return self::HTML;

				default  :
					return self::JSON;

			}

		} else {
			return $this->contentType;
		}

	}

	/**
	 * Send the content type
	 */
	public function sendContentType() {

		if(
			Route::getRequestedWith() !== 'cli' and
			headers_sent() === FALSE
		) {
			header('Content-Type: '.$this->getContentType());
		}

	}

	/**
	 * Build the Content-Disposition of an attachment
	 *
	 * Un en-tête HTTP ne transporte en principe que de l'ASCII, mais les navigateurs lisent les
	 * octets UTF-8 de filename= tels quels : l'accent y reste. La seconde forme, filename* de la
	 * RFC 6266 en UTF-8 pourcent-encodé, prime chez ceux qui la connaissent et couvre ceux qui
	 * décodent l'en-tête en ISO-8859-1 et rendraient « nÃ©e.pdf », comme Ajax.Query avant 66f07e9f5.
	 */
	public static function getContentDisposition(string $filename): string {

		$filename = str_replace(['"', "\r", "\n"], '', $filename);

		return 'attachment; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename);

	}

	public function sendContentDisposition() {
		if($this->contentDisposition !== NULL) {
			header('Content-Disposition: '.$this->contentDisposition);
		}
	}

}

/**
 * Null action: nothing is done
 */
class VoidAction extends Action {

	/**
	 * Nothing is done
	 */
	#[\Override]
	public function run(): void {

		switch(Route::getRequestedWith()) {

			case 'ajax' :
				(new JsonAction([]))->run();
				break;

			default :
				break;

		}

	}

}

/**
 * Status action: nothing is done and a code is sent to the browser
 */
class StatusAction extends Action {

	public function __construct(int $code) {

		// Une ligne de commande n'a aucun en-tête à envoyer, et header() y lève « headers already sent »
		// dès qu'une sortie a précédé, comme l'encadré d'une exception non rattrapée : ce Warning se
		// consignerait en double de l'exception. Le SAPI décide, pas Route::getRequestedWith() : en dev,
		// une requête HTTP qui se dit cli garde son code de statut.
		$header = (PHP_SAPI === 'cli') ? $this->getHeaderCode($code) : $this->setStatusCode($code);

		if(Route::getRequestedWith() === 'cli') {
			echo $header."\n";
		}

		parent::__construct();

	}

	#[\Override]
	public function run(): void {

	}

}

/**
 * Flow action: print arbitrary data
 */
class DataAction extends Action {

	/**
	 * Some data
	 *
	 * @var string
	 */
	protected $data = '';

	/**
	 * Create the action with some data
	 *
	 * @param string $data
	 * @param string $contentType
	 */
	public function __construct(string $data = '', string $contentType = Action::HTML, ?string $filename = NULL) {

		if($data !== NULL) {
			$this->set($data);
		}

		if($contentType !== NULL) {
			$this->setContentType($contentType);
		}

		if($filename !== NULL) {
			$this->contentDisposition = $this->getContentDisposition($filename);
		}

		parent::__construct();

	}

	/**
	 * Set some data do print
	 *
	 * @param string $data
	 */
	public function set(string $data) {
		$this->data = (string)$data;
	}

	/**
	 * Get current data
	 *
	 * @return string
	 */
	public function get() {
		return $this->data;
	}

	/**
	 * Print data
	 */
	#[\Override]
	public function run(): void {

		$this->sendContentType();
		if($this->contentDisposition !== NULL) {
			$this->sendContentDisposition();
		}

		// Ce qui part ici est souvent un fichier déposé par un utilisateur : le navigateur s'en tient au
		// type déclaré et ne devine pas du HTML ou un script dans son contenu.
		if(headers_sent() === FALSE) {
			header('X-Content-Type-Options: nosniff');
		}

		echo $this->data;

	}

}

/**
 * Envoie un fichier du disque sans le charger en mémoire : une archive ou un justificatif peut peser
 * plus que la limite de mémoire de PHP. `HttpRoute` ouvre un tampon de sortie sans borne, que
 * l'action vide et referme avant de lire le fichier, sinon le tampon accumulerait tout le fichier.
 * Le fichier porte des données d'un utilisateur : aucun cache ne le garde.
 *
 * Un fichier temporaire se passe avec `delete: TRUE`. Il s'efface à la fin du processus, par une
 * fonction d'arrêt, que l'envoi aille au bout, que le client coupe pendant `readfile()` (PHP arrête
 * alors le script sans passer par un `finally`), ou que l'action ne soit jamais jouée. Ce qui précède
 * le `throw`, l'écriture du fichier comprise, reste à protéger par la page.
 */
class FileAction extends Action {

	public function __construct(
		protected string $file,
		string $contentType,
		string $filename,
		bool $delete = FALSE
	) {

		if(is_file($file) === FALSE) {
			throw new Exception('File '.$file.' does not exist');
		}

		$this->setContentType($contentType);
		$this->contentDisposition = $this->getContentDisposition($filename);

		if($delete) {
			register_shutdown_function(function() use($file) {
				if(is_file($file)) {
					unlink($file);
				}
			});
		}

		parent::__construct();

	}

	#[\Override]
	public function run(): void {

		// En ligne de commande, aucun tampon ni en-tête ne part vers un navigateur : les tampons qui
		// restent sont à l'appelant.
		if(Route::getRequestedWith() !== 'cli') {

			while(ob_get_level() > 0) {
				ob_end_clean();
			}

			if(headers_sent() === FALSE) {
				$this->sendContentType();
				$this->sendContentDisposition();
				header('X-Content-Type-Options: nosniff');
				header('Cache-Control: no-store');
				header('Content-Length: '.filesize($this->file));
			}

		}

		readfile($this->file);

	}

}

/**
 * User input is wrong and you don't want to explain why to him (ie: user tried to hack something)
 */
abstract class NotAction extends Action {

	protected ?string $wrong = NULL;
	protected string $request;

	protected ?Action $alternateAction;

	/**
	 * Create the action
	 *
	 * @param string $message Internal message (for debug only)
	 * @param Action $alternateAction Action thrown in 'preprod' and 'prod' mode (default is 404 error)
	 */
	public function __construct(string $message, ?Action $alternateAction) {

		if(LIME_ENV === ENV_DEV or LIME_ENV === ENV_PROD) {

			$backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

			if(
				($backtrace[1]['class'] ?? NULL) === 'Action' and
				($backtrace[1]['function'] ?? NULL) === '__callStatic'
			) {
				$start = 2;
			} else {
				$start = 1;
			}

			$backtrace = array_slice($backtrace, $start);

			ob_start();
			\dev\ErrorPhpLib::handleFromBacktrace($backtrace, $message);
			$this->wrong = ob_get_clean();

		}

		$this->alternateAction = $alternateAction;

	}

	protected function convert($value): string {

		$text = '';

		if($value !== NULL) {

			if($value instanceof Element) {
				$text .= ': '.$value->getModule();
				if(isset($value['id'])) {
					$text .= ' #'.$value['id'];
				}
				$text .= '';
			} else if(is_scalar($value)) {
				$text .= ': '.$value;
			}

		}

		return $text;

	}

	#[\Override]
	public function run(): void {

		if($this->alternateAction) {
			$this->alternateAction->run();
		} else {

			$data = new stdClass();
			$data->error = $this->wrong;

			Page::run($this->request, data: $data);

		}

	}

}

class NotExistsAction extends NotAction {

	protected string $request = 'error:404';

	public function __construct($value = '', ?Action $alternateAction = NULL, ?string $error = NULL) {

		$message = 'Data does not exist';
		$message .= $this->convert($value);

		if($error) {
			$message .= ' ('.$error.')';
		}

		parent::__construct($message, $alternateAction);

	}

}

class NotExpectedAction extends NotAction {

	protected string $request = 'error:404';

	public function __construct($value = '', ?Action $alternateAction = NULL, ?string $error = NULL) {

		$message = 'Data is unexpected';
		$message .= $this->convert($value);

		if($error) {
			$message .= ' ('.$error.')';
		}

		parent::__construct($message, $alternateAction);

	}

}

class NotAllowedAction extends NotAction {

	protected string $request = 'error:403';

	public function __construct($value = '', ?Action $alternateAction = NULL, ?string $error = NULL) {

		$message = 'Data access is not allowed';
		$message .= $this->convert($value);

		if($error) {
			$message .= ' ('.$error.')';
		}

		parent::__construct($message, $alternateAction);

	}

}

/**
 * FailAction: handle fails
 */
class FailAction extends Action {

	/**
	 * Create the action with some data
	 *
	 * @param mixed $fail A FailWatch object or a fail string
	 */
	public function __construct(
		protected FailWatch|string $fail,
		protected array $arguments = []
	) {

	}

	/**
	 * Les fails de l'action, pour qui les rend autrement qu'en page ou en instructions ajax : l'API les
	 * rend en erreurs JSON (`ApiRoute::run()`).
	 */
	public function getFailWatch(): FailWatch {

		if(is_string($this->fail)) {
			return Fail::watch($this->fail, $this->arguments);
		} else {
			return $this->fail;
		}

	}

	#[\Override]
	public function run(): void {

		$fw = $this->getFailWatch();

		switch(Route::getRequestedWith()) {

			case 'cli' :
			case 'http' :
				(new DataAction((string)$fw."\n"))->run();
				break;

			default :

				$t = new AjaxTemplate();
				$t->js()->errors($fw);

				(new JsonAction($t
					->pushInstructions()
					->getOutput()))->run();

				break;

		}

	}

}

/**
 * LineAction
 */
class LineAction extends DataAction {

	/**
	 * Create the action with some data
	 *
	 */
	public function __construct(string $message) {
		parent::__construct($message."\n");
	}

}

class PageAction extends Action {

	public function __construct(
		protected string $request
	) {

	}

	#[\Override]
	public function run(): void {
		Page::run($this->request);
	}

}

/**
 * Reload action: reload the current page
 */
class ReloadAction extends Action {

	protected bool $layer = FALSE;

	public function __construct(
		protected string $package = '',
		protected string $fqn = '',
		protected array $options = [],
		protected array $highlight = []
	) {

	}

	#[\Override]
	public function run(): void {

		// Une adresse ne porte que la clé du message, sans ses options : un message qui en a besoin ne
		// survit pas à un chargement complet de la page.
		$success = ($this->package and $this->fqn and $this->options === []) ? $this->package.'\\'.$this->fqn : '';

		switch(Route::getRequestedWith()) {

			case 'cli' :
			case 'http' :

				$url = $_SERVER['REQUEST_URI'];

				if($success !== '') {
					$url .= strpos($url, '?') === FALSE ? '?' : '&';
					$url .= 'success='.$success;
				}

				throw new RedirectAction($url);

			case 'ajax' :

				$t = new AjaxTemplate();

				if($this->layer) {
					$t->ajaxReloadLayer($success);
				} else {
					$t->ajaxReload(success: $success);
				}

				if($this->package and $this->fqn) {
					$t->js()->success($this->package, $this->fqn, $this->options);
				}

				if($this->highlight) {
					$t->js()->highlight($this->highlight);
				}

				(new JsonAction($t
					->pushInstructions()
					->getOutput()))->run();

		}

	}

}

class ReloadLayerAction extends ReloadAction {

	protected bool $layer = TRUE;

}

/**
 * History action: navigates in the history
 */
class HistoryAction extends Action {

	public function __construct(
		protected int $number,
		protected string $package = '',
		protected string $fqn = '',
		protected array $highlight = []
	) {

	}

	#[\Override]
	public function run(): void {

		switch(Route::getRequestedWith()) {

			case 'cli' :
			case 'http' :
				throw new DataAction('<script>history.go('.$this->number.')</script>');

			case 'ajax' :

				$t = new AjaxTemplate();
				$t->js()->moveHistory($this->number);

				if($this->package and $this->fqn) {
					$t->js()->success($this->package, $this->fqn);
				}

				if($this->highlight) {
					$t->js()->highlight($this->highlight);
				}

				(new JsonAction($t
					->pushInstructions()
					->getOutput()))->run();

		}

	}

}

/**
 * History action: go back to history
 */
class BackAction extends HistoryAction {

	public function __construct(string $package = '', string $fqn = '', array $highlight = []) {
		parent::__construct(-1, $package, $fqn, $highlight);
	}

}

/**
 * History action: go forward to history
 */
class ForwardAction extends HistoryAction {

	public function __construct(string $package = '', string $fqn = '', array $highlight = []) {
		parent::__construct(1, $package, $fqn, $highlight);
	}

}

/**
 * Action wich consists to redirect to a specific URL
 */
class RedirectAction extends Action {

	/**
	 * RedirectAction constructor
	 *
	 * @param string $url URL to redirect to
	 * @param stdClass $data Add data for JSON output only
	 * @param string $httpStatus Http status
	 */
	public function __construct(
		protected string $url,
		protected string $mode = 'assign',
		protected string $httpStatus = "HTTP/1.1 301 Moved Permanently"
	) {

	}

	#[\Override]
	public function run(): void {

		switch(Route::getRequestedWith()) {

			case 'http' :

				header($this->httpStatus);
				header('Location: '.$this->url);

				break;

			case 'cli' :
				echo "Redirect: ".$this->url."\n";
				break;

			default :
				$this->setContentType('application/json; charset=utf-8');
				$this->sendContentType();

				$json = new AjaxTemplate()
				   ->redirect($this->url, $this->mode)
					->pushInstructions()
					->getOutput();

				new JsonAction($json)->run();
				break;

		}
	}

}

/**
 * Action wich consists to redirect permanently to a specific URL
 */
class PermanentRedirectAction extends Action {

	/**
	 * Http status
	 *
	 * @var string
	 */
	protected string $httpStatus = 'HTTP/1.1 301 Moved Permanently';

	public function __construct(
		protected string $url
	) {

	}

	#[\Override]
	public function run(): void {

		header($this->httpStatus);
		header('Location: '.$this->url);

	}

}

/**
 * Action wich consists to redirect temporarily to a specific URL
 */
class TemporaryRedirectAction extends PermanentRedirectAction {

	protected string $httpStatus = 'HTTP/1.1 302 Moved Temporarily';

}

/**
 * Takes an array and produces JSON
 */
class JsonAction extends Action {

	/**
	 * Content type
	 *
	 * @var string
	 */
	protected ?string $contentType = 'application/json; charset=utf-8';

	/**
	 * Some data
	 *
	 * @var array
	 */
	protected $data = [];

	/**
	 * Create a JsonAction with some data
	 *
	 * @param array $data
	 */
	public function __construct(array $data = []) {

		$this->data = $data;

		parent::__construct();


	}

	/**
	 * Print data
	 */
	#[\Override]
	public function run(): void {

		$this->sendContentType();

		echo JsonView::formatArray($this->data);

	}

}

/**
 * Takes an array and outputs CSV
 */
class CsvAction extends Action {

	/**
	 * Content type
	 */
	protected ?string $contentType = 'application/csv; charset=utf-8';

	/**
	 * Some lines
	 */
	protected array $lines;

	/**
	 * Create a CsvAction with some lines
	 */
	public function __construct(array $lines, string $filename) {

		$this->lines = $lines;
		$this->contentDisposition = $this->getContentDisposition($filename);

		parent::__construct();


	}

	/**
	 * Print data
	 */
	#[\Override]
	public function run(): void {

		$this->sendContentType();
		$this->sendContentDisposition();

		echo \util\CsvLib::toCsv($this->lines, ',');

	}

}

/**
 * Takes some sheets and outputs a spreadsheet (.xlsx), as described by \util\XlsxLib::build()
 */
class XlsxAction extends Action {

	/**
	 * Content type
	 */
	protected ?string $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

	/**
	 * Some sheets
	 */
	protected array $sheets;

	/**
	 * Create a XlsxAction with some sheets
	 */
	public function __construct(array $sheets, string $filename) {

		$this->sheets = $sheets;
		$this->contentDisposition = $this->getContentDisposition($filename);

		parent::__construct();

	}

	/**
	 * Print data
	 */
	#[\Override]
	public function run(): void {

		$this->sendContentType();
		$this->sendContentDisposition();

		echo \util\XlsxLib::build($this->sheets);

	}

}

/**
 * Takes a string and outputs PDF
 *
 */
class PdfAction extends Action {

	/**
	 * Content type
	 *
	 * @var string
	 */
	protected ?string $contentType = 'application/pdf; charset=utf-8';

	/**
	 * Some data
	 *
	 * @var array
	 */
	protected $data;

	/**
	 * Create a CsvAction with some data
	 *
	 * @param array $data
	 */
	public function __construct(string $data, string $filename) {

		$this->data = $data;
		$this->contentDisposition = $this->getContentDisposition($filename);

		parent::__construct();


	}

	/**
	 * Print data
	 */
	#[\Override]
	public function run(): void {

		$this->sendContentType();
		$this->sendContentDisposition();

		echo $this->data;

	}

}

/**
 * Action which lets a PHP script to format
 */
class ViewAction extends Action {

	/**
	 * View filename
	 *
	 */
	protected ?string $viewFile;

	/**
	 * View name
	 */
	protected ?string $viewName;

	public function __construct(
		protected ?stdClass $data = NULL,
		protected ?string $path = NULL,
		protected ?View $view = NULL
	) {

		if($this->data === NULL) {
			$this->data = new stdClass;
		}

	}

	public function getViewFile(): ?string {
		return $this->viewFile;
	}

	public function getViewName(): ?string {
		return $this->viewName;
	}

	#[\Override]
	public function run(): void {

		if($this->view !== NULL) {
			$view = $this->view;
		} else {

			if($this->path === NULL) {

				$request = Page::getRequest();

				$this->viewFile = Package::getFileFromUri($request, 'view');
				$this->viewName = Page::getName();

			} else {

				if(strpos($this->path, ':') === 0) {

					$request = Page::getRequest();

					$this->viewFile = Package::getFileFromUri($request, 'view');
					$this->viewName = substr($this->path, 1);

				} else {

					if(strpos($this->path, ':') !== FALSE) {

						$request = strstr($this->path, ':', TRUE);

						$this->viewFile = Package::getFileFromUri($request, 'view');
						$this->viewName = substr($this->path, strpos($this->path, ':') + 1);

					} else {

						$request = $this->path;

						$this->viewFile = Package::getFileFromUri($request, 'view');
						$this->viewName = 'index';

					}

				}

			}

			if($this->viewFile === NULL) {

				throw new Exception("View '".$this->path."' does not exist");

			} else {

				require_once $this->viewFile;

			}

			if($this->gzip) {
				ob_start('ob_gzhandler');
			} else {
				ob_start();
			}

			$view = View::get($this->viewName, $this);

		}

		if($this->hasContentType() === FALSE) {
			$this->setContentType($view->getContentType());
		}

		$this->sendContentType();

		$this->render($view);

	}

	public function render(View $view): void {

		$view->render($this->data);

	}

}

?>
