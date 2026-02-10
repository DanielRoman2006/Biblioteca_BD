<?php

namespace PHPMailer\PHPMailer;

/**
 * PHPMailer RFC821 SMTP email transport class.
 */
class SMTP
{
    const VERSION = '6.6.0';
    const CRLF = "\r\n";
    const DEFAULT_PORT = 25;
    const MAX_LINE_LENGTH = 998;
    const DEBUG_OFF = 0;
    const DEBUG_CLIENT = 1;
    const DEBUG_SERVER = 2;
    const DEBUG_CONNECTION = 3;
    const DEBUG_LOWLEVEL = 4;

    public $Version = self::VERSION;
    public $SMTP_PORT = self::DEFAULT_PORT;
    public $CRLF = self::CRLF;
    public $do_debug = self::DEBUG_OFF;
    public $Debugoutput = 'echo';
    public $do_verp = false;
    public $Timeout = 300;
    public $Timelimit = 30;

    protected $smtp_conn;
    protected $error = [];
    protected $last_reply = '';

    public function connect($host, $port = null, $timeout = 30)
    {
        if (null === $port) {
            $port = self::DEFAULT_PORT;
        }

        // Configuración específica para Gmail SMTP
        if ($host === 'smtp.gmail.com' && $port == 587) {
            // Conectar sin SSL primero
            $this->smtp_conn = fsockopen($host, $port, $errno, $errstr, $timeout);
            
            if (!$this->smtp_conn) {
                $this->setError("Failed to connect to server: $errstr ($errno)");
                return false;
            }
            
            // Leer respuesta inicial
            $this->last_reply = $this->get_lines();
            if (!$this->checkResponse($this->last_reply, 220)) {
                return false;
            }
            
            // Enviar EHLO
            if (!$this->sendCommand('EHLO', $host, 250)) {
                return false;
            }
            
            // Iniciar STARTTLS
            if (!$this->sendCommand('STARTTLS', '', 220)) {
                return false;
            }
            
            // Habilitar cifrado TLS
            if (!stream_socket_enable_crypto($this->smtp_conn, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                $this->setError("Failed to enable TLS encryption");
                return false;
            }
            
            // Enviar EHLO nuevamente después de TLS
            return $this->sendCommand('EHLO', $host, 250);
        } else {
            // Conexión estándar para otros servidores
            $this->smtp_conn = fsockopen($host, $port, $errno, $errstr, $timeout);
            
            if (!$this->smtp_conn) {
                $this->setError("Failed to connect to server: $errstr ($errno)");
                return false;
            }

            $this->last_reply = $this->get_lines();
            return $this->checkResponse($this->last_reply, 220);
        }
    }

    public function hello($host = '')
    {
        if (empty($host)) {
            $host = 'localhost';
        }
        return $this->sendCommand('EHLO', $host, 250);
    }

    public function authenticate($username, $password, $authtype = null)
    {
        // Usar AUTH LOGIN para Gmail
        if (!$this->sendCommand('AUTH LOGIN', '', 334)) {
            return false;
        }
        if (!$this->sendCommand(base64_encode($username), '', 334)) {
            return false;
        }
        if (!$this->sendCommand(base64_encode($password), '', [235, 334])) {
            return false;
        }
        return true;
    }

    public function mail($from)
    {
        return $this->sendCommand('MAIL FROM', '<' . $from . '>', 250);
    }

    public function recipient($address)
    {
        return $this->sendCommand('RCPT TO', '<' . $address . '>', [250, 251]);
    }

    public function data($msg_data)
    {
        if (!$this->sendCommand('DATA', '', 354)) {
            return false;
        }
        
        $lines = explode("\n", $msg_data);
        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            if (strpos($line, '.') === 0) {
                $line = '.' . $line;
            }
            fputs($this->smtp_conn, $line . self::CRLF);
        }
        
        fputs($this->smtp_conn, '.' . self::CRLF);
        $this->last_reply = $this->get_lines();
        return $this->checkResponse($this->last_reply, 250);
    }

    public function quit($close_on_error = true)
    {
        $noerror = $this->sendCommand('QUIT', '', 221);
        $err = $this->error;
        $this->close();
        $this->error = $err;
        return $noerror;
    }

    public function close()
    {
        $this->error = [];
        $this->last_reply = '';
        if (is_resource($this->smtp_conn)) {
            fclose($this->smtp_conn);
        }
    }

    protected function sendCommand($command, $commandstring, $expect)
    {
        if (!is_resource($this->smtp_conn)) {
            $this->setError('Connection not established');
            return false;
        }

        if ($commandstring !== '') {
            $commandstring = ' ' . $commandstring;
        }
        
        $cmd = $command . $commandstring . self::CRLF;
        
        // Debug output
        if ($this->do_debug >= self::DEBUG_CLIENT) {
            $this->debugOutput("CLIENT -> SERVER: " . trim($cmd));
        }
        
        fputs($this->smtp_conn, $cmd);
        $this->last_reply = $this->get_lines();
        
        // Debug output
        if ($this->do_debug >= self::DEBUG_SERVER) {
            $this->debugOutput("SERVER -> CLIENT: " . trim($this->last_reply));
        }
        
        if (is_array($expect)) {
            return $this->checkResponseArray($this->last_reply, $expect);
        }
        return $this->checkResponse($this->last_reply, $expect);
    }

    protected function get_lines()
    {
        if (!is_resource($this->smtp_conn)) {
            return '';
        }
        
        $data = '';
        $endtime = time() + $this->Timeout;
        stream_set_timeout($this->smtp_conn, $this->Timeout, 0);
        
        while (is_resource($this->smtp_conn) && !feof($this->smtp_conn)) {
            $str = fgets($this->smtp_conn, 515);
            if ($str === false) {
                break;
            }
            $data .= $str;
            // Verificar si es la última línea (código seguido de espacio)
            if (strlen($str) >= 4 && $str[3] == ' ') {
                break;
            }
            if (time() > $endtime) {
                $this->setError('SMTP timeout');
                break;
            }
        }
        return $data;
    }

    protected function checkResponse($str, $code)
    {
        if (substr($str, 0, 3) == $code) {
            return true;
        }
        $this->setError("Expected response code $code but got: $str");
        return false;
    }

    protected function checkResponseArray($str, $codes)
    {
        $code = substr($str, 0, 3);
        if (in_array($code, $codes, true)) {
            return true;
        }
        $this->setError("Expected response codes " . implode(', ', $codes) . " but got: $str");
        return false;
    }

    public function getLastReply()
    {
        return $this->last_reply;
    }

    public function setDebugLevel($level)
    {
        $this->do_debug = $level;
    }

    public function setDebugOutput($method)
    {
        $this->Debugoutput = $method;
    }

    public function setTimeout($timeout)
    {
        $this->Timeout = $timeout;
    }

    protected function setError($message)
    {
        $this->error[] = $message;
        if ($this->do_debug >= self::DEBUG_CONNECTION) {
            $this->debugOutput("ERROR: " . $message);
        }
    }
    
    protected function debugOutput($str)
    {
        if (is_callable($this->Debugoutput)) {
            call_user_func($this->Debugoutput, $str, $this->do_debug);
        } else {
            echo $str . "\n";
        }
    }
}
?>
