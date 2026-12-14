<?php
// GENERATED CODE -- DO NOT EDIT!

namespace ChernegaSergiy\XAuth\Grpc;

/**
 */
class AuthServiceClient extends \Grpc\BaseStub {

    /**
     * @param string $hostname hostname
     * @param array $opts channel options
     * @param \Grpc\Channel $channel (optional) re-use channel object
     */
    public function __construct($hostname, $opts, $channel = null) {
        parent::__construct($hostname, $opts, $channel);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\AuthStepRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function ProcessAuthStep(\ChernegaSergiy\XAuth\Grpc\AuthStepRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/ProcessAuthStep',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\AuthStepResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\SessionRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function ValidateSession(\ChernegaSergiy\XAuth\Grpc\SessionRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/ValidateSession',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\SessionResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\EndSessionRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function EndSession(\ChernegaSergiy\XAuth\Grpc\EndSessionRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/EndSession',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\EndSessionResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\BidiStreamingCall
     */
    public function ConnectServer($metadata = [], $options = []) {
        return $this->_bidiRequest('/xauth.v1.AuthService/ConnectServer',
        ['\ChernegaSergiy\XAuth\Grpc\CoreCommand', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\OAuthTokenRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function GenerateOAuthToken(\ChernegaSergiy\XAuth\Grpc\OAuthTokenRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/GenerateOAuthToken',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\OAuthTokenResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\OAuthRevokeRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function RevokeOAuthToken(\ChernegaSergiy\XAuth\Grpc\OAuthRevokeRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/RevokeOAuthToken',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\OAuthRevokeResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\PlayerInfoRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function GetPlayerInfo(\ChernegaSergiy\XAuth\Grpc\PlayerInfoRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/GetPlayerInfo',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\PlayerInfoResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \ChernegaSergiy\XAuth\Grpc\ForcePasswordChangeRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function ForcePasswordChange(\ChernegaSergiy\XAuth\Grpc\ForcePasswordChangeRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/xauth.v1.AuthService/ForcePasswordChange',
        $argument,
        ['\ChernegaSergiy\XAuth\Grpc\ForcePasswordChangeResponse', 'decode'],
        $metadata, $options);
    }
}
