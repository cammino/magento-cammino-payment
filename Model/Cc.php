<?php
class Cammino_Payment_Model_Cc extends Mage_Payment_Model_Method_Abstract
{
    protected $_code = 'cammino_payment_cc';
    protected $_isGateway                   = true;
    protected $_canUseForMultishipping      = false;
    protected $_isInitializeNeeded          = true;
    protected $_canUseInternal              = true;
    protected $_formBlockType = 'cammino_payment/form_cc';
    protected $_infoBlockType = 'cammino_payment/info_cc';
    protected $_canOrder  = true;
    protected $_canRefund = true;
    protected $_canRefundInvoicePartial = false;
    protected $_canCapture = true;

    /**
     * O cartão já foi cobrado no gateway durante o checkout (_placeOrder),
     * então não há nada pra cobrar aqui de novo - isso só existe pra permitir
     * que a fatura fique com estado "Paid" (em vez de "Open"), que é o que o
     * Magento exige pra liberar o botão de reembolso online na nota de crédito.
     *
     * Seta o transaction_id na fatura (com o id real da Appmax, já salvo em
     * cammino_payment_transaction_id) - sem isso o Magento nunca libera o
     * botão de reembolso online, mesmo com _canCapture/_canRefund = true.
     *
     * @param Varien_Object $payment
     * @param float $amount
     * @return $this
     */
    public function capture(Varien_Object $payment, $amount)
    {
        $transactionId = $payment->getCamminoPaymentTransactionId();
        if ($transactionId) {
            $payment->setTransactionId($transactionId);
            $payment->setIsTransactionClosed(0);
        }
        return $this;
    }

    /**
     * @param string $paymentAction
     * @param object $stateObject
     * @return $this
     */
    public function initialize($paymentAction, $stateObject)
    {
        $payment = $this->getInfoInstance();
        $order = $payment->getOrder();

        $this->_placeOrder($payment, $order->getBaseTotalDue());

        return $this;
    }

    /**
     * Botão "Reembolsar Online" na nota de crédito. Só sabemos processar
     * automaticamente pelo gateway Appmax por enquanto - os outros seguem
     * exigindo reembolso manual (offline) direto no painel do gateway.
     *
     * @param Varien_Object $payment
     * @param float $amount
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function refund(Varien_Object $payment, $amount)
    {
        $order = $payment->getOrder();
        $gateway = Mage::getStoreConfig("payment/cammino_payment_cc/gateway");

        if ($gateway != 'appmax') {
            Mage::throwException('Reembolso online não suportado para o gateway "' . $gateway . '". Faça o reembolso direto no painel do gateway.');
        }

        $requestJson = [
            "store_id" => Mage::getStoreConfig("payment/cammino_payment_config/store_id"),
            "order_id" => $order->getIncrementId(),
            "amount" => (float) $amount,
        ];

        $jsonBody = json_encode($requestJson);
        Mage::log('REQUEST REFUND::: ' . $jsonBody, null, 'payment.log');

        $url = Mage::getStoreConfig("payment/cammino_payment_config/api_url") . '/transactions/refund';
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonBody);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($jsonBody),
            'apikey: ' . Mage::getStoreConfig("payment/cammino_payment_config/api_key")
        ));
        $response = curl_exec($curl);
        $responseArray = json_decode($response, true);
        curl_close($curl);

        Mage::log('RESPONSE REFUND::: ' . $response, null, 'payment.log');

        if (!$responseArray || $responseArray['status'] == 'error') {
            $message = ($responseArray && isset($responseArray['message'])) ? $responseArray['message'] : 'Sem resposta da API de pagamento.';
            Mage::throwException('Erro ao solicitar reembolso: ' . $message);
        }

        return $this;
    }

    /**
     * @param mixed $data
     * @return $this|Mage_Payment_Model_Info
     * @throws Mage_Core_Exception
     */
    public function assignData($data)
    {

        // Mage::log(" ----- assignData Cammino Payment CC ------", null, 'payment.log');

        if (!($data instanceof Varien_Object)) {
            $data = new Varien_Object($data);
        }

        $info = $this->getInfoInstance();
        $additional = array();

        if ($data->getCamminoPaymentCcCcOwner()) {
            $additional['cammino_payment_cc_cc_owner'] = $data->getCamminoPaymentCcCcOwner();
        }

        if ($data->getCamminoPaymentCcCcNumber()) {
            $additional['cammino_payment_cc_cc_number'] = $data->getCamminoPaymentCcCcNumber();
        }

        if ($data->getCamminoPaymentCcExpiration()) {
            $additional['cammino_payment_cc_expiration'] = $data->getCamminoPaymentCcExpiration();
        }

        if ($data->getCamminoPaymentCcExpirationYr()) {
            $additional['cammino_payment_cc_expiration_yr'] = $data->getCamminoPaymentCcExpirationYr();
        }

        if ($data->getCamminoPaymentCcCcCid()) {
            $additional['cammino_payment_cc_cc_cid'] = $data->getCamminoPaymentCcCcCid();
        }

        if ($data->getCamminoPaymentCcCpf()) {
            $additional['cammino_payment_cc_cpf'] = $data->getCamminoPaymentCcCpf();
        }

        if ($data->getInstallments()) {
            $additional['installments'] = $data->getInstallments();
        }

        if ($data->getCamminoPaymentCcPagarmeCardHash()) {
            $additional['cammino_payment_cc_pagarme_card_hash'] = $data->getCamminoPaymentCcPagarmeCardHash();
        }

        if ($data->getCamminoPaymentCcZaazAccessToken()) {
            $additional['cammino_payment_cc_zaaz_access_token'] = $data->getCamminoPaymentCcZaazAccessToken();
        }

        if ($data->getCamminoPaymentCcZaazCardHash()) {
            $additional['cammino_payment_cc_zaaz_card_hash'] = $data->getCamminoPaymentCcZaazCardHash();
        }

        if ($data->getCamminoPaymentCcAppmaxCardToken()) {
            $additional['cammino_payment_cc_appmax_card_token'] = $data->getCamminoPaymentCcAppmaxCardToken();
        }

        if ($data->getCamminoPaymentCcIpagCardToken()) {
            $additional['cammino_payment_cc_ipag_card_token'] = $data->getCamminoPaymentCcIpagCardToken();
        }

        if ($additional) {
            $info->setAdditionalInformation($additional);
            // Mage::log($info->getAdditionalInformation(), null, 'payment.log');
        }
        return $this;
    }

    /**
     * @param Mage_Sales_Model_Order_Payment $payment
     * @param $amount
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function _placeOrder(Mage_Sales_Model_Order_Payment $payment, $amount)
    {

        try {

            Mage::log(' --- Place Order - Cammino Payment - CC ---', null, 'payment.log');

            $order           = $payment->getOrder();
            $items           = $order->getAllItems();
            $customer        = $order->getCustomer();
            $shippingAddress = $order->getShippingAddress();
            $billingAddress  = $order->getBillingAddress();
            $capture         = Mage::getStoreConfig("payment/cammino_payment_cc/authorize_capture");

            $gateway = Mage::getStoreConfig("payment/cammino_payment_cc/gateway");
            if (empty(Mage::getStoreConfig("payment/cammino_payment_" . $gateway . "/active"))) {
                throw new Exception('Sem gateway de pagamento configurado ou gateway desativado.');
            }

            $requestJson = [
                "type" => "authorization",
                "store_id" => Mage::getStoreConfig("payment/cammino_payment_config/store_id"),
                "order_id" => $order->getIncrementId(),
                "status" => "pending",
                "amount" => $order->getGrandTotal(),
                "shipping_amount" => $order->getShippingAmount(),
                "discount_amount" => abs((float) $order->getDiscountAmount()) + abs((float) $order->getLoyaltytax()),
                "interest_amount" => (float) $order->getFeeAmount(),
                "method" => $gateway . "_cc",
                "session" => "",
                "mode" => ($capture) ? "authorize_capture" : "authorize",
                "customer" => [
                    "id" => $customer->getId(),
                    "name" => $customer->getFirstname() . ' ' . $customer->getLastname(),
                    "email" => $customer->getEmail(),
                    "type" => (strlen($customer->getTaxvat()) > 11) ? 'CNPJ' : 'CPF',
                    "document" => $customer->getTaxvat(),
                    "phone" => $billingAddress->getTelephone(),
                    "birthday" => $customer->getDob(),
                    "country" => "Brasil",
                    "ip" => Mage::helper('core/http')->getRemoteAddr()
                ],
                "billing" => [
                    "address1" => (!empty($billingAddress->getStreet()[0])) ? $billingAddress->getStreet()[0] : '', //rua
                    "address2" => (!empty($billingAddress->getStreet()[1])) ? $billingAddress->getStreet()[1] : '', //numero
                    "address3" => (!empty($billingAddress->getStreet()[2])) ? $billingAddress->getStreet()[2] : '', //complemento
                    "address4" => (!empty($billingAddress->getStreet()[3])) ? $billingAddress->getStreet()[3] : '', //bairro
                    "city" => $billingAddress->getCity(),
                    "region" => self::getRegionSigla($billingAddress->getRegion()),
                    "country" => "Brasil",
                    "zipcode" => str_replace('-', '', $billingAddress->getPostcode()),
                ],
                "shipping" => [
                    "address1" => (!empty($shippingAddress->getStreet()[0])) ? $shippingAddress->getStreet()[0] : '', //rua
                    "address2" => (!empty($shippingAddress->getStreet()[1])) ? $shippingAddress->getStreet()[1] : '', //numero
                    "address3" => (!empty($shippingAddress->getStreet()[2])) ? $shippingAddress->getStreet()[2] : '', //complemento
                    "address4" => (!empty($shippingAddress->getStreet()[3])) ? $shippingAddress->getStreet()[3] : '', //bairro
                    "city" => $shippingAddress->getCity(),
                    "region" => self::getRegionSigla($shippingAddress->getRegion()),
                    "country" => "Brasil",
                    "zipcode" => str_replace('-', '', $shippingAddress->getPostcode()),
                ],
                "items" => [],
                "ip" => ""
            ];
            
            //Credit card data
            $requestJson['cc_installments'] = $payment->getAdditionalInformation()['installments'];
            $requestJson['cc_owner'] = $payment->getAdditionalInformation()['cammino_payment_cc_cc_owner'];
            $requestJson["cc_owner_document"] = $payment->getAdditionalInformation()['cammino_payment_cc_cpf'];
            if ($gateway == 'zaaz') {
                $requestJson['access_token'] = $payment->getAdditionalInformation()['cammino_payment_cc_zaaz_access_token'];
                $requestJson['cc_token'] = $payment->getAdditionalInformation()['cammino_payment_cc_zaaz_card_hash'];
            } else if ($gateway == 'pagarme5') {
                $requestJson['cc_token'] = $payment->getAdditionalInformation()['cammino_payment_cc_pagarme_card_hash'];
            } else if ($gateway == 'appmax') {
                $requestJson['cc_token'] = $payment->getAdditionalInformation()['cammino_payment_cc_appmax_card_token'];
                $requestJson['cc_number'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_cc_number'));
                $requestJson['cc_cvv'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_cc_cid'));
                $requestJson['cc_expiration_month'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration'));
                $requestJson['cc_expiration_year'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration_yr'));
            } else if ($gateway == 'ipag') {
                if (!empty($payment->getAdditionalInformation('cammino_payment_cc_ipag_card_token'))) {
                    $requestJson['cc_token'] = $payment->getAdditionalInformation('cammino_payment_cc_ipag_card_token');
                }
                $requestJson["cc_brand"] = self::getCcBrand($payment->getAdditionalInformation('cammino_payment_cc_cc_number'));
                $requestJson['cc_number'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_cc_number'));
                $requestJson['cc_cvv'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_cc_cid'));
                $requestJson['cc_expiration'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration') . '/' . $payment->getAdditionalInformation('cammino_payment_cc_expiration_yr'));
                $requestJson['cc_expiration_month'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration'));
                $requestJson['cc_expiration_year'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration_yr'));
            } else {
              $requestJson["cc_brand"] = self::getCcBrand($payment->getAdditionalInformation('cammino_payment_cc_cc_number'));
              $requestJson['cc_number'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_cc_number'));
              // Mage::log($requestJson['cc_number'], null, 'payment.log');
              $requestJson['cc_cvv'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_cc_cid'));
              $requestJson['cc_expiration'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration') . '/' . $payment->getAdditionalInformation('cammino_payment_cc_expiration_yr'));
              $requestJson['cc_expiration_month'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration'));
              $requestJson['cc_expiration_year'] = self::encrypt($payment->getAdditionalInformation('cammino_payment_cc_expiration_yr'));
            }
            //Pagseguro sender hash
            if ($gateway == 'pagseguro') {
              $requestJson['sender_hash'] = $payment->getAdditionalInformation('sender_hash');
            }

            foreach ($items as $item) {
                $requestJson["items"][] = [
                    "sku" => $item->getSku(),
                    "name" => $item->getName(),
                    "price" => $item->getPrice(),
                    "qty" => $item->getQtyOrdered()
                ];
            }

            $jsonBody = json_encode($requestJson);

            Mage::log('REQUEST::: ' . $jsonBody, null, 'payment.log');

            $url = Mage::getStoreConfig("payment/cammino_payment_config/api_url") . '/transactions';
            $curl = curl_init($url);
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, 'POST');
            curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonBody);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Content-Length: ' . strlen($jsonBody),
                'apikey: ' . Mage::getStoreConfig("payment/cammino_payment_config/api_key")
            ));
            $response = curl_exec($curl);
            $responseArray = json_decode($response, true);
            curl_close($curl);

            Mage::log('RESPONSE::: ' . $response, null, 'payment.log');

            if ($responseArray['status'] == 'error') {
                Mage::throwException('Erro no pagamento: ' . $responseArray['message']);
                throw new Exception('Erro no pagamento: ' . $responseArray['message']);
            }

            $payment
                ->setCamminoPaymentTransactionId($responseArray['transaction_id'])
                ->setCamminoPaymentDigitableLine($responseArray['digitable_line'])
                ->setCamminoPaymentUrl($responseArray['url'])
                ->save();

            if (($gateway == 'zaaz') || ($gateway == 'cielo') || ($gateway == 'erede')) {
                $invoice = Mage::getModel('sales/service_order', $order)->prepareInvoice();
                $invoice->setRequestedCaptureCase(Mage_Sales_Model_Order_Invoice::CAPTURE_OFFLINE);
                $invoice->register();
                $invoice->getOrder()->setIsInProcess(true);
                $transactionSave = Mage::getModel('core/resource_transaction')
                    ->addObject($invoice)
                    ->addObject($invoice->getOrder());
                $transactionSave->save();
            }

            return $this;
            
        } catch (Mage_Core_Exception $e) {
            Mage::throwException($e->getMessage());
            Mage::log('erro: ' . $e->getMessage(), null, 'payment.log');
        } catch (Exception $e) {
            Mage::throwException($e->getMessage());
            Mage::log('erro: ' . $e->getMessage(), null, 'payment.log');
        }

    }
    
    private function encrypt($plaintext) {
        // Mage::log($plaintext, null, 'payment.log');
        $password       = 'lbwyBzfgzUIvXZFShJuikaWvLJhIVq36';
        $iv_size        = openssl_cipher_iv_length('aes-256-cbc');
        $iv             = openssl_random_pseudo_bytes($iv_size);
        $ciphertext     = openssl_encrypt($plaintext, 'aes-256-cbc', $password, OPENSSL_RAW_DATA, $iv);
        $ciphertext_hex = bin2hex($ciphertext);
        $iv_hex         = bin2hex($iv);
        return "$iv_hex:$ciphertext_hex";
    }

    private function getCcBrand($number) {
      switch ($number[0]) {
          case 3:
              if ($number[1] == 6 || $number[1] == 8) {
                $brand = "Diners";
              } else if ($number[1] == 4 || $number[1] == 7) {
                $brand = "American Express";
              } else if ($number[1] == 5) {
                $brand = "JCB";
              }
              break;
          case 4:
              $brand = "Visa";
              break;
          case 5:
              if ($number[1] < 6) {
                $brand = "Master";
              } else {
                $brand = "Elo";
              }
              break;
          case 6:
              $brand = "Discover";
              break;
      }
      return $brand;
    }

    private function getRegionSigla($needle)
    {
        $regions = [
            ["Sigla" => "AC", "Nome" => "Acre"],
            ["Sigla" => "AL", "Nome" => "Alagoas"],
            ["Sigla" => "AP", "Nome" => "Amapá"],
            ["Sigla" => "AM", "Nome" => "Amazonas"],
            ["Sigla" => "BA", "Nome" => "Bahia"],
            ["Sigla" => "CE", "Nome" => "Ceará"],
            ["Sigla" => "DF", "Nome" => "Distrito Federal"],
            ["Sigla" => "ES", "Nome" => "Espírito Santo"],
            ["Sigla" => "GO", "Nome" => "Goiás"],
            ["Sigla" => "MA", "Nome" => "Maranhão"],
            ["Sigla" => "MT", "Nome" => "Mato Grosso"],
            ["Sigla" => "MS", "Nome" => "Mato Grosso do Sul"],
            ["Sigla" => "MG", "Nome" => "Minas Gerais"],
            ["Sigla" => "PA", "Nome" => "Pará"],
            ["Sigla" => "PB", "Nome" => "Paraíba"],
            ["Sigla" => "PR", "Nome" => "Paraná"],
            ["Sigla" => "PE", "Nome" => "Pernambuco"],
            ["Sigla" => "PI", "Nome" => "Piauí"],
            ["Sigla" => "RJ", "Nome" => "Rio de Janeiro"],
            ["Sigla" => "RN", "Nome" => "Rio Grande do Norte"],
            ["Sigla" => "RS", "Nome" => "Rio Grande do Sul"],
            ["Sigla" => "RO", "Nome" => "Rondônia"],
            ["Sigla" => "RR", "Nome" => "Roraima"],
            ["Sigla" => "SC", "Nome" => "Santa Catarina"],
            ["Sigla" => "SP", "Nome" => "São Paulo"],
            ["Sigla" => "SE", "Nome" => "Sergipe"],
            ["Sigla" => "TO", "Nome" => "Tocantins"]
        ];
        $sigla = '';
        foreach ($regions as $region) {
            if ($region['Nome'] == $needle) {
                $sigla = $region['Sigla'];
            }
        }
        return $sigla;
    }
}
