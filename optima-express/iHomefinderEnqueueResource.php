<?php

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class iHomefinderEnqueueResource
{
    
    private static $instance;
    private $displayRules;

    private $httpHeaders = array();
    private $httpStatusCode;
    private $header = array();
    private $footer = array();
    private $metaTags = array();

    private function __construct()
    {
        $this->displayRules = iHomefinderDisplayRules::getInstance();
    }
    
    public static function getInstance()
    {
        if (!isset(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function enqueue()
    {
        if ($this->displayRules->isKestrel()) {
            $admin = iHomefinderAdmin::getInstance();
            $stateManager = iHomefinderStateManager::getInstance();
            $config = [];
            // Only the public authentication token is published. The registration (activation)
            // key is a secret and never reaches page output (MAX-4708). It is empty until the
            // first successful registration, in which case the key is omitted.
            $authenticationToken = $admin->getAuthenticationToken();
            if (is_scalar($authenticationToken) && trim((string) $authenticationToken) !== "") {
                $config["authenticationToken"] = (string) $authenticationToken;
            }
            $config["platform"] = "wordpress";
            if ($this->displayRules->isKestrelDetail()) {
                $config["sessionId"] = $stateManager->getSessionId();
                $config["leadCaptureUserId"] = $stateManager->getLeadCaptureUserId();
            }
            $json = json_encode($config);
            $this->addToHeader(
                "
				<script>
					window.ihfKestrel = window.ihfKestrel || {};
					ihfKestrel.config = {$json};
				</script>
			"
            );
        }
        if ($this->displayRules->isKestrel()) { // We need to load the Kestrel script in another way
            wp_enqueue_script("ihf-kestrel", iHomefinderConstants::KESTREL_URL . "/ihf-kestrel.js");
        }

        if (!$this->displayRules->isKestrelAll()) {
            wp_enqueue_script("jquery");
            $remoteRequest = new iHomefinderRequestor();
            $remoteRequest
                ->addParameter("requestType", "resources")
                ->setCacheExpiration(60*60);
            $remoteResponse = $remoteRequest->remoteGetRequest();
            if ($remoteResponse->hasCss()) {
                $items = $remoteResponse->getCss();
                foreach ($items as $item) {
                    // The items are SimpleXMLElement nodes. WordPress 7.2 prints no tag for a
                    // source that is not a string, so cast both before handing them over (MAX-5117).
                    $handle = (string) $item->name;
                    $src = (string) $item->url;
                    $footer = false;
                    if ((string) $item->position === "footer") {
                        $footer = true;
                    }
                    wp_enqueue_style($handle, $src, null, null, $footer);
                }
            }
            if ($remoteResponse->hasJs()) {
                $items = $remoteResponse->getJs();
                foreach ($items as $item) {
                    $handle = (string) $item->name;
                    $src = (string) $item->url;
                    $footer = false;
                    if ((string) $item->position === "footer") {
                        $footer = true;
                    }
                    wp_enqueue_script($handle, $src, array("jquery"), null, $footer);
                }
            }
        }
    }
    
    public function addToHeader($value)
    {
        $this->header[] = $value;
    }
    
    public function getHeader()
    {
        echo get_option(iHomefinderConstants::CSS_OVERRIDE_OPTION, null);
        foreach ($this->header as $value) {
            echo $value;
        }
    }
    
    public function addToFooter($value)
    {
        $this->footer[] = $value;
    }
    
    public function getFooter()
    {
        foreach ($this->footer as $value) {
            echo $value;
        }
    }
    
    public function addToMetaTags($value)
    {
        $this->metaTags[] = $value;
    }
    
    public function getMetaTags()
    {
        foreach ($this->metaTags as $value) {
            echo $value;
        }
    }
    
    public function addHttpHeader($httpHeader)
    {
        $this->httpHeaders[] = $httpHeader;
    }
    
    public function outputHttpHeaders()
    {
        if (!headers_sent()) {
            foreach ($this->httpHeaders as $value) {
                header($value, true);
            }
        }
    }
    
    public function setHttpStatusCode($httpStatusCode)
    {
        $this->httpStatusCode = $httpStatusCode;
    }
    
    public function outputHttpsStatus()
    {
        if ($this->httpStatusCode !== null && !is_404()) {
            status_header($this->httpStatusCode);
        }
    }
}
