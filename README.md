# untitlecorp 로컬 개발 환경

crm(관리자 / CMS)과 saas(출결 서비스)를 로컬에서 함께 개발하면서 서로 연동해 볼 수 있도록,
nginx와 MySQL을 infra 레포 하나로 공유하는 구조입니다.

## 폴더 구조

```
untitlecorp/
├── infra/      # 공용 인프라 (nginx 라우터, MySQL) — 먼저 실행
├── crm/        # 관리자 / CMS (Laravel + Filament)
└── saas/       # 출결 서비스
```

세 폴더는 각각 별도의 git 레포입니다.

## 전체 흐름

```
브라우저
 ├─ crm.localhost  ─→ infra-nginx ─→ crm-web  ─→ crm-app  ─→ infra-mysql (crm DB)
 └─ saas.localhost ─→ infra-nginx ─→ saas-web ─→ saas-app ─→ infra-mysql (saas DB)
```

- infra-nginx는 도메인을 보고 각 앱의 웹 컨테이너로 넘기기만 합니다.
- 각 앱은 자기 레포에서 자기 웹 서버와 앱 컨테이너를 관리합니다.
- MySQL은 하나를 같이 쓰고, DB와 계정은 앱별로 분리되어 있습니다.

## 버전

| 구분 | 버전 |
|---|---|
| Nginx | 1.30 (nginx:1.30-alpine) |
| MySQL | 8.4 LTS (mysql:8.4) |
| 타임존 | UTC (화면 표시만 각 앱에서 변환) |
| 문자셋 | utf8mb4 / utf8mb4_unicode_ci |

---

## 1. infra 실행 (처음 한 번)

```bash
cd infra
cp .env.example .env
```

`.env`에서 비밀번호(`YOUR_...`)만 자기 값으로 바꿉니다. 포트, DB 이름, 계정 이름은 그대로 둡니다.

```bash
docker compose up -d
docker compose ps
```

`infra-nginx`가 running, `infra-mysql`이 healthy이면 완료입니다.

### 확인

```bash
curl -i http://crm.localhost     # 앱이 없으면 502 (정상)
curl -i http://saas.localhost    # 앱이 없으면 502 (정상)
curl -i http://localhost         # 응답 없이 끊김 (정상)
```

```bash
# DB와 계정 확인 (root 비밀번호 입력)
docker compose exec mysql mysql -uroot -p -e "SHOW DATABASES; SELECT user, host FROM mysql.user;"

# 계정별 권한 확인 (각 계정은 자기 DB만 보여야 함)
docker compose exec mysql mysql -u<CRM_DB_USERNAME> -p -e "SHOW DATABASES;"
docker compose exec mysql mysql -u<SAAS_DB_USERNAME> -p -e "SHOW DATABASES;"
```

---

## 2. 도메인

| 도메인 | 연결 대상 | 서비스 |
|---|---|---|
| crm.localhost | crm-web:80 | 관리자 / CMS |
| saas.localhost | saas-web:80 | 출결 서비스 |
| 그 외 | 연결 끊음 (444) | - |

`*.localhost`는 Chrome, Firefox, curl에서 자동으로 127.0.0.1로 연결됩니다.
접속이 안 되면 `/etc/hosts`에 아래 줄을 추가합니다.

```
127.0.0.1 crm.localhost saas.localhost
```

---

## 3. 네트워크

infra가 만드는 공용 네트워크 2개에 각 앱이 붙습니다.

| 네트워크 | 붙는 컨테이너 | 용도 |
|---|---|---|
| web | infra-nginx, 각 앱의 웹/앱 컨테이너 | 도메인 라우팅, 서버 간 API 통신 |
| db | infra-mysql, 각 앱의 앱 컨테이너 | DB 접속 |

---

## 4. 앱 레포가 지켜야 할 규칙

각 앱의 `docker-compose.yml`은 아래 규칙만 지키면 됩니다.

1. infra의 네트워크에 외부 네트워크로 붙는다

```yaml
networks:
  web:
    external: true
    name: web
  db:
    external: true
    name: db
```

2. 웹 컨테이너 이름을 정해진 값으로 한다
   - crm: `crm-web`
   - saas: `saas-web`
3. 웹 컨테이너는 컨테이너 안에서 80번 포트로 응답한다
4. 호스트 포트(ports)는 열지 않는다 (외부 요청은 infra-nginx가 넘겨줌)

### DB 접속 정보 (앱 컨테이너 기준)

| 항목 | 값 |
|---|---|
| DB_HOST | `infra-mysql` |
| DB_PORT | `3306` |
| DB_DATABASE / USERNAME / PASSWORD | infra `.env`의 앱별 값과 동일 |

맥의 DB 툴(TablePlus 등)에서 접속할 때는 `localhost:3306`을 씁니다.

---

## 5. 실행 순서

1. infra 먼저 실행 (네트워크와 DB가 여기서 만들어짐)
2. 그다음 crm, saas를 각자 실행 (순서 무관)

어느 한쪽 앱이 꺼져 있어도 다른 쪽과 infra는 정상 동작합니다.
꺼진 앱의 도메인만 502를 반환합니다.

---

## 6. 자주 쓰는 명령

```bash
# nginx 설정 수정 후 적용 (재시작 없이)
docker compose exec nginx nginx -t
docker compose exec nginx nginx -s reload

# 로그 보기
docker compose logs -f nginx
docker compose logs -f mysql

# 전체 중지 (데이터 유지)
docker compose down
```

### MySQL 초기화 (주의)

init 스크립트(`mysql/init/01-databases.sh`)는 볼륨이 처음 만들어질 때 한 번만 실행됩니다.
`.env`의 DB 정보를 바꾼 뒤 다시 적용하려면 볼륨을 지워야 합니다.

```bash
docker compose down -v
docker compose up -d
```

이 명령은 crm과 saas의 데이터를 모두 지웁니다.

---

## 7. 규칙

- 저장하는 시간은 모두 UTC입니다. 화면 표시만 각 앱에서 변환합니다.
- `.env`는 git에 올리지 않습니다. `.env.example`만 올리고, 비밀번호는 각자 설정합니다.
- 각 DB 계정은 자기 DB에만 권한이 있습니다. 서로의 데이터는 API로 주고받습니다.