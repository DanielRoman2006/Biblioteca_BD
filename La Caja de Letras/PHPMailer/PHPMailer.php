<?php

namespace PHPMailer\PHPMailer;

use Exception;

/**
 * PHPMailer - PHP email creation and transport class.
 */
class PHPMailer
{
    const VERSION = '6.6.0';
    const CHARSET_ASCII = 'us-ascii';
    const CHARSET_ISO88591 = 'iso-8859-1';
    const CHARSET_UTF8 = 'utf-8';
    const CONTENT_TYPE_PLAINTEXT = 'text/plain';
    const CONTENT_TYPE_TEXT_CALENDAR = 'text/calendar';
    const CONTENT_TYPE_TEXT_HTML = 'text/html';
    const CONTENT_TYPE_MULTIPART_ALTERNATIVE = 'multipart/alternative';
    const CONTENT_TYPE_MULTIPART_MIXED = 'multipart/mixed';
    const CONTENT_TYPE_MULTIPART_RELATED = 'multipart/related';
    const ENCODING_7BIT = '7bit';
    const ENCODING_8BIT = '8bit';
    const ENCODING_BASE64 = 'base64';
    const ENCODING_BINARY = 'binary';
    const ENCODING_QUOTED_PRINTABLE = 'quoted-printable';
    const ENCRYPTION_STARTTLS = 'tls';
    const ENCRYPTION_SMTPS = 'ssl';
    const ICAL_METHOD_REQUEST = 'REQUEST';
    const ICAL_METHOD_PUBLISH = 'PUBLISH';
    const ICAL_METHOD_REPLY = 'REPLY';
    const ICAL_METHOD_ADD = 'ADD';
    const ICAL_METHOD_CANCEL = 'CANCEL';
    const ICAL_METHOD_REFRESH = 'REFRESH';
    const ICAL_METHOD_COUNTER = 'COUNTER';
    const ICAL_METHOD_DECLINECOUNTER = 'DECLINECOUNTER';

    public $Priority;
    public $CharSet = self::CHARSET_ISO88591;
    public $ContentType = self::CONTENT_TYPE_TEXT_HTML;
    public $Encoding = self::ENCODING_8BIT;
    public $ErrorInfo = '';
    public $From = '';
    public $FromName = '';
    public $Sender = '';
    public $Subject = '';
    public $Body = '';
    public $AltBody = '';
    public $Ical = '';
    public $WordWrap = 0;
    public $Mailer = 'mail';
    public $Sendmail = '/usr/sbin/sendmail';
    public $UseSendmailOptions = true;
    public $PluginDir = '';
    public $confirmedTLS = false;
    public $Hostname = '';
    public $Host = 'localhost';
    public $Port = 587;
    public $Helo = '';
    public $SMTPAuth = false;
    public $SMTPOptions = [];
    public $Username = '';
    public $Password = '';
    public $AuthType = '';
    public $Realm = '';
    public $Workstation = '';
    public $Timeout = 300;
    public $SMTPDebug = 0;
    public $Debugoutput = 'echo';
    public $SMTPKeepAlive = false;
    public $SMTPSecure = '';
    public $SMTPAutoTLS = true;
    public $DKIM_domain = '';
    public $DKIM_private = '';
    public $DKIM_private_string = '';
    public $DKIM_selector = '';
    public $DKIM_passphrase = '';
    public $DKIM_identity = '';

    protected $smtp;
    protected $to = [];
    protected $cc = [];
    protected $bcc = [];
    protected $ReplyTo = [];
    protected $all_recipients = [];
    protected $recipientCount = 0;
    protected $recipientCnt = 0;
    protected $LastError = '';
    protected $exceptions = false;

    public function __construct($exceptions = null)
    {
        if ($exceptions !== null) {
            $this->exceptions = (bool)$exceptions;
        }
    }

    public function isSMTP()
    {
        $this->Mailer = 'smtp';
    }

    public function setFrom($address, $name = '', $auto = true)
    {
        $address = trim($address);
        $name = trim(preg_replace('/[\r\n]+/', '', $name));
        if (!$this->validateAddress($address)) {
            $this->setError('Invalid address: ' . $address);
            return false;
        }
        $this->From = $address;
        $this->FromName = $name;
        return true;
    }

    public function addAddress($address, $name = '')
    {
        return $this->addOrEnqueueAnAddress('to', $address, $name);
    }

    protected function addOrEnqueueAnAddress($kind, $address, $name = '')
    {
        $address = trim($address);
        $name = trim(preg_replace('/[\r\n]+/', '', $name));
        if (!$this->validateAddress($address)) {
            $this->setError('Invalid address: ' . $address);
            return false;
        }
        if ('to' === $kind) {
            $this->to[$address] = $name;
        }
        $this->all_recipients[strtolower($address)] = true;
        return true;
    }

    public function validateAddress($address, $patternselect = null)
    {
        return (boolean)filter_var($address, FILTER_VALIDATE_EMAIL);
    }

    public function isHTML($isHtml = true)
    {
        if ($isHtml) {
            $this->ContentType = self::CONTENT_TYPE_TEXT_HTML;
        } else {
            $this->ContentType = self::CONTENT_TYPE_PLAINTEXT;
        }
    }

    public function send()
    {
        try {
            if (!$this->preSend()) {
                return false;
            }
            return $this->postSend();
        } catch (Exception $exc) {
            $this->mailHeader = '';
            $this->setError($exc->getMessage());
            if ($this->exceptions) {
                throw $exc;
            }
            return false;
        }
    }

    public function preSend()
    {
        if ('smtp' === $this->Mailer) {
            if (!$this->smtpConnect()) {
                return false;
            }
        }
        return true;
    }

    public function postSend()
    {
        if ('smtp' === $this->Mailer) {
            return $this->smtpSend();
        }
        return true;
    }

    protected function smtpConnect()
    {
        if (null === $this->smtp) {
            $this->smtp = new SMTP();
        }

        $this->smtp->setTimeout($this->Timeout);
        $this->smtp->setDebugLevel($this->SMTPDebug);
        $this->smtp->setDebugOutput($this->Debugoutput);

        if (!$this->smtp->connect($this->Host, $this->Port, $this->Timeout)) {
            $this->setError('SMTP connect() failed: ' . $this->smtp->getLastReply());
            return false;
        }

        // No necesitamos hacer hello() manualmente porque connect() ya lo hace
        
        if ($this->SMTPAuth) {
            if (!$this->smtp->authenticate($this->Username, $this->Password)) {
                $this->setError('SMTP authentication failed: ' . $this->smtp->getLastReply());
                return false;
            }
        }

        return true;
    }

    protected function smtpSend()
    {
        $bad_rcpt = [];
        if (!$this->smtp->mail($this->From)) {
            $this->setError('SMTP Error: ' . $this->smtp->getLastReply());
            return false;
        }

        foreach (array_keys($this->to) as $address) {
            if (!$this->smtp->recipient($address)) {
                $bad_rcpt[] = $address;
                $this->setError('SMTP Error: ' . $this->smtp->getLastReply());
            }
        }

        if (count($bad_rcpt) > 0) {
            return false;
        }

        if (!$this->smtp->data($this->createBody())) {
            $this->setError('SMTP Error: ' . $this->smtp->getLastReply());
            return false;
        }

        return true;
    }

    protected function createBody()
    {
        $body = $this->createHeader();
        $body .= "\r\n\r\n";
        $body .= $this->Body;
        return $body;
    }

    protected function createHeader()
    {
        $result = '';
        $result .= 'From: ' . $this->addrFormat([$this->From => $this->FromName]) . "\r\n";
        
        if (count($this->to) > 0) {
            $result .= 'To: ' . $this->addrFormat($this->to) . "\r\n";
        }
        
        $result .= 'Subject: ' . $this->Subject . "\r\n";
        $result .= 'Content-Type: ' . $this->ContentType . '; charset=' . $this->CharSet . "\r\n";
        
        return $result;
    }

    protected function addrFormat($addr)
    {
        if (is_array($addr)) {
            $addresses = [];
            foreach ($addr as $address => $name) {
                if (!empty($name)) {
                    $addresses[] = $name . ' <' . $address . '>';
                } else {
                    $addresses[] = $address;
                }
            }
            return implode(', ', $addresses);
        }
        return $addr;
    }

    protected function setError($msg)
    {
        $this->ErrorInfo = $msg;
        $this->LastError = $msg;
    }
}
?>
