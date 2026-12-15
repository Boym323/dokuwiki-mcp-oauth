<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

use League\OAuth2\Server\Entities as E;
use League\OAuth2\Server\Entities\Traits as T;
use League\OAuth2\Server\Repositories as R;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use PDO;

final class Client implements E\ClientEntityInterface {
    use T\EntityTrait, T\ClientTrait;
    public function __construct(array $cfg) {
        $this->setIdentifier($cfg['client_id']);
        $this->name = 'ChatGPT';
        $this->redirectUri = $cfg['redirect_uri'];
        $this->isConfidential = true;
    }
}
final class Scope implements E\ScopeEntityInterface {
    use T\EntityTrait;
    public function __construct(string $id) { $this->setIdentifier($id); }
    public function jsonSerialize(): string { return $this->getIdentifier(); }
}
final class User implements E\UserEntityInterface {
    use T\EntityTrait;
    public function __construct(string $id) { $this->setIdentifier($id); }
}
final class Access implements E\AccessTokenEntityInterface {
    use T\EntityTrait, T\TokenEntityTrait, T\AccessTokenTrait;
}
final class Code implements E\AuthCodeEntityInterface {
    use T\EntityTrait, T\TokenEntityTrait, T\AuthCodeTrait;
}
final class Refresh implements E\RefreshTokenEntityInterface {
    use T\EntityTrait, T\RefreshTokenTrait;
}

/** All tokens are bound to one configured client, wiki identity and resource. */
final class Store implements R\ClientRepositoryInterface, R\ScopeRepositoryInterface,
    R\AccessTokenRepositoryInterface, R\AuthCodeRepositoryInterface, R\RefreshTokenRepositoryInterface {
    public readonly PDO $db;
    public bool $refreshReplay = false;
    public function __construct(private array $cfg) {
        $this->db = new PDO('sqlite:'.$cfg['state_dir'].'/oauth.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 10,
        ]);
        $this->db->exec('CREATE TABLE IF NOT EXISTS tokens (
            kind TEXT NOT NULL, id TEXT NOT NULL, expires INTEGER NOT NULL,
            binding TEXT NOT NULL, revoked INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY(kind,id))');
    }
    /** Called only after a successful exchange, inside its existing transaction.
     * Expired records no longer participate in authentication or replay detection.
     * Limit each cleanup to avoid an unbounded DELETE on older installations. */
    public function pruneExpired(): int {
        if (!$this->db->inTransaction()) throw new \LogicException('Token retention requires an exchange transaction.');
        $this->db->exec('CREATE INDEX IF NOT EXISTS tokens_expires_idx ON tokens(expires)');
        $s=$this->db->prepare('DELETE FROM tokens WHERE rowid IN (
            SELECT rowid FROM tokens WHERE expires<=? ORDER BY expires,rowid LIMIT 256)');
        $s->execute([time()]);
        return $s->rowCount();
    }
    private function binding(): string {
        $binding=[$this->cfg['client_id'], $this->cfg['user'],
            $this->cfg['resource'], $this->cfg['client_secret_hash'], $this->cfg['redirect_uri'],
            $this->cfg['enable_writes'], $this->cfg['write_pages'], hash('sha256',$this->cfg['upstream_token'])];
        // Preserve the v0.3.0 binding only when media policy has never been enabled.
        if(!empty($this->cfg['media_write_epoch'])) $binding[]=['media',$this->cfg['media_write_epoch'],$this->cfg['media_write_ids']??[]];
        if(($this->cfg['media_write_acl_all']??false)===true) $binding[]=['media_acl_all',true];
        if(!empty($this->cfg['media_file_hosts'])) $binding[]=['file_hosts',$this->cfg['media_file_hosts']];
        if(($this->cfg['media_file_public_https']??false)===true) $binding[]=['public_https',true];
        if(!empty($this->cfg['page_delete_epoch'])) $binding[]=['page_delete',$this->cfg['page_delete_epoch'],$this->cfg['delete_pages']??[]];
        return hash('sha256',json_encode($binding,JSON_THROW_ON_ERROR));
    }
    private function persist(string $kind, object $entity): void {
        try {
            $s=$this->db->prepare('INSERT INTO tokens(kind,id,expires,binding) VALUES(?,?,?,?)');
            $s->execute([$kind,$entity->getIdentifier(),$entity->getExpiryDateTime()->getTimestamp(),$this->binding()]);
        } catch (\PDOException $e) {
            if ($e->getCode()==='23000') throw UniqueTokenIdentifierConstraintViolationException::create();
            throw $e;
        }
    }
    private function revoke(string $kind,string $id): void {
        $s=$this->db->prepare('UPDATE tokens SET revoked=1 WHERE kind=? AND id=?');
        $s->execute([$kind,$id]);
    }
    private function revoked(string $kind,string $id): bool {
        $s=$this->db->prepare('SELECT 1 FROM tokens WHERE kind=? AND id=? AND expires>? AND binding=? AND revoked=0');
        $s->execute([$kind,$id,time(),$this->binding()]);
        return $s->fetchColumn()===false;
    }
    public function getClientEntity(string $clientIdentifier): ?E\ClientEntityInterface {
        return hash_equals($this->cfg['client_id'],$clientIdentifier) ? new Client($this->cfg) : null;
    }
    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool {
        return $this->getClientEntity($clientIdentifier)!==null &&
            in_array($grantType,['authorization_code','refresh_token'],true) &&
            $clientSecret!==null && password_verify($clientSecret,$this->cfg['client_secret_hash']);
    }
    public function getScopeEntityByIdentifier(string $identifier): ?E\ScopeEntityInterface {
        return in_array($identifier,['wiki:read','wiki:write','wiki:media:read','wiki:media:write','wiki:delete'],true) ? new Scope($identifier) : null;
    }
    public function finalizeScopes(array $scopes,string $grantType,E\ClientEntityInterface $clientEntity,
        ?string $userIdentifier=null,?string $authCodeId=null): array {
        if ($userIdentifier!==$this->cfg['user']) return [];
        return array_values(array_filter($scopes,fn($s)=>in_array($s->getIdentifier(),['wiki:read','wiki:media:read'],true) ||
            ($s->getIdentifier()==='wiki:write' && $this->cfg['enable_writes']===true) ||
            ($s->getIdentifier()==='wiki:delete' && $this->cfg['enable_writes']===true && !empty($this->cfg['delete_pages'])) ||
            ($s->getIdentifier()==='wiki:media:write' && (($this->cfg['media_write_acl_all']??false)===true || !empty($this->cfg['media_write_ids'])))));
    }
    public function getNewToken(E\ClientEntityInterface $clientEntity,array $scopes,?string $userIdentifier=null): E\AccessTokenEntityInterface {
        $a=new Access(); $a->setClient($clientEntity);
        if($userIdentifier!==null) $a->setUserIdentifier($userIdentifier);
        foreach($scopes as $s) $a->addScope($s);
        return $a;
    }
    public function persistNewAccessToken(E\AccessTokenEntityInterface $a): void {$this->persist('access',$a);}
    public function revokeAccessToken(string $tokenId): void {$this->revoke('access',$tokenId);}
    public function isAccessTokenRevoked(string $tokenId): bool {return $this->revoked('access',$tokenId);}
    public function getNewAuthCode(): E\AuthCodeEntityInterface {return new Code();}
    public function persistNewAuthCode(E\AuthCodeEntityInterface $a): void {$this->persist('code',$a);}
    public function revokeAuthCode(string $codeId): void {$this->revoke('code',$codeId);}
    public function isAuthCodeRevoked(string $codeId): bool {return $this->revoked('code',$codeId);}
    public function getNewRefreshToken(): ?E\RefreshTokenEntityInterface {return new Refresh();}
    public function persistNewRefreshToken(E\RefreshTokenEntityInterface $a): void {$this->persist('refresh',$a);}
    public function revokeRefreshToken(string $tokenId): void {$this->revoke('refresh',$tokenId);}
    public function isRefreshTokenRevoked(string $tokenId): bool {
        $s=$this->db->prepare("SELECT revoked FROM tokens WHERE kind='refresh' AND id=? AND expires>? AND binding=?");
        $s->execute([$tokenId,time(),$this->binding()]);
        $v=$s->fetchColumn();
        if($v!==false && (int)$v===1) $this->refreshReplay=true;
        return $v===false || (int)$v!==0;
    }
    public function revokeBinding(): void {
        $s=$this->db->prepare('UPDATE tokens SET revoked=1 WHERE binding=?');
        $s->execute([$this->binding()]);
    }
}
