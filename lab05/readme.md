# IW05: Crearea playbook-urilor Ansible pentru configurarea serverelor

## Scopul lucrării

Învățarea creării playbook-urilor Ansible pentru automatizarea configurării serverelor și integrarea lor în pipeline-uri Jenkins.

---

## 1. Descrierea proiectului

### Ideea pe scurt

În lab04, Jenkins **testa** automat codul PHP. În lab05 mergem mai departe: Jenkins **pregătește un server** și **pune aplicația pe el**, tot automat.

Pentru partea de server folosim **Ansible**. Ansible este un program căruia îi scrii într-un fișier (numit **playbook**) cum trebuie să arate un server: „să aibă Apache, să aibă PHP, site-ul să fie în folderul X”. Ansible intră pe server prin SSH și face singur tot ce lipsește.

**Exemplu:** fără Ansible, ca să pregătești un server ai intra pe el și ai scrie de mână `apt install apache2`, `apt install php`, ai edita fișiere de configurare… Dacă ai 10 servere, faci asta de 10 ori și sigur greșești pe undeva. Cu Ansible scrii pașii o singură dată, apoi îi rulezi pe oricâte servere.

### Cine ce face (4 containere)

| Container | Rol | Analogie |
|---|---|---|
| `jenkins-controller` | interfața Jenkins (`localhost:8080`), pornește pipeline-urile | **șeful** – dă ordine |
| `ssh-agent` | are PHP + Composer, rulează testele PHPUnit | **muncitorul-tester** |
| `ansible-agent` | are Ansible, rulează playbook-urile | **muncitorul-instalator** |
| `test-server` | un Ubuntu „gol” cu SSH; Ansible îl transformă în server web | **casa** în care se mută aplicația |

```
                   ┌────────────────────┐
     Tu ─────────► │ jenkins-controller │ ◄──── GitHub (codul, playbook-urile, pipeline-urile)
                   │      (șeful)       │
                   └───┬────────────┬───┘
             SSH       │            │      SSH
    (jenkins_agent_ssh_key)       (jenkins_ansible_agent_key)
                       ▼            ▼
             ┌───────────┐    ┌───────────────┐   SSH ca utilizator „ansible”   ┌─────────────┐
             │ ssh-agent │    │ ansible-agent │ ──────────────────────────────► │ test-server │
             │ PHPUnit   │    │ Ansible       │   (ansible_test_server_key)     │ Apache+PHP  │
             └───────────┘    └───────────────┘                                 └──────┬──────┘
                                                                                       │ port 80
                                                                          browser: http://localhost:8081
```

### Cele trei chei SSH

Fiecare săgeată „SSH” de mai sus are propria pereche de chei (**lacăt** = cheia publică `.pub`, pus pe ușa celui la care se intră; **cheie** = cheia privată, ținută de cel care intră):

| Pereche de chei | Cine intră | La cine | Unde e lacătul (.pub) | Unde e cheia (privată) |
|---|---|---|---|---|
| `jenkins_agent_ssh_key` | Jenkins | ssh-agent | în ssh-agent (prin `.env`) | Jenkins Credentials |
| `jenkins_ansible_agent_key` | Jenkins | ansible-agent | în ansible-agent (copiată la build) | Jenkins Credentials |
| `ansible_test_server_key` | Ansible | test-server (ca `ansible`) | în test-server (copiată la build) | în ansible-agent (copiată la build) |

### Cele trei pipeline-uri

| Pipeline | Rulează pe | Ce face |
|---|---|---|
| `php_build_and_test_pipeline.groovy` | ssh-agent | clonează repo → `composer install` → PHPUnit → raport teste |
| `ansible_setup_pipeline.groovy` | ansible-agent | clonează repo → rulează `setup_test_server.yml` (Apache + PHP + virtual host) |
| `php_deploy_pipeline.groovy` | ansible-agent | clonează repo → copiază aplicația pe test-server → verifică pagina |

### Structura folderului

```
lab05/
├── compose.yaml                 # cele 4 containere
├── Dockerfile.ssh_agent         # agent PHP (ca în lab04)
├── Dockerfile.ansible_agent     # agent cu Ansible (Ubuntu)
├── Dockerfile.test_server       # serverul de test (Ubuntu + SSH + utilizatorul ansible)
├── .env.example                 # model pentru .env
├── .gitignore / .dockerignore / .gitattributes
├── ansible/
│   ├── hosts.ini                # inventarul: unde e serverul și cum ne conectăm
│   ├── setup_test_server.yml    # playbook: Apache + PHP + virtual host
│   ├── deploy_php_app.yml       # playbook: copierea aplicației pe server
│   └── templates/
│       └── php-app.conf.j2      # șablonul virtual host-ului Apache
├── pipelines/
│   ├── php_build_and_test_pipeline.groovy
│   ├── ansible_setup_pipeline.groovy
│   └── php_deploy_pipeline.groovy
├── php-app/                     # proiectul PHP din lab04 + o pagină web
│   ├── public/index.php         # pagina afișată în browser
│   ├── src/                     # Calculator.php, StringHelper.php
│   ├── tests/                   # testele PHPUnit
│   ├── composer.json
│   └── phpunit.xml
└── readme.md
```

> `secrets/` (cheile) și `.env` nu se urcă pe GitHub – sunt în `.gitignore`.

---

## 2. Pașii de rulare – de la zero până la browser

Toate comenzile sunt pentru **PowerShell** pe Windows. Unde scrie „Enter de două ori”, la întrebarea despre passphrase apeși Enter de două ori (fără parolă).

### Pasul 0. Oprește containerele din lab04

Containerele din lab05 au aceleași nume (`jenkins-controller`, `ssh-agent`) și același port 8080, deci cele vechi trebuie oprite:

```powershell
cd "D:\Universitate\Anul III\Automation\lab04"
docker compose down
```

> **Nu** folosi `docker compose down -v`! `-v` șterge volumul Jenkins. Lab05 refolosește volumul din lab04 (`lab04_jenkins_home`), deci contul `admin`, plugin-urile, credențialul și nodul `ssh-agent1` rămân configurate.

### Pasul 1. Pune fișierele în folderul lab05

Dezarhivează `lab05.zip` în `D:\Universitate\Anul III\Automation\`, astfel încât să ai `Automation\lab05\compose.yaml`.

Apoi copiază din lab04 cheia ssh-agent-ului și fișierul `.env` (aceeași cheie, deci Jenkins o recunoaște deja):

```powershell
cd "D:\Universitate\Anul III\Automation\lab05"
Copy-Item ..\lab04\secrets -Destination .\secrets -Recurse
Copy-Item ..\lab04\.env -Destination .\.env
```

### Pasul 2. Generează cele două chei noi

```powershell
ssh-keygen -t ed25519 -f secrets/jenkins_ansible_agent_key
ssh-keygen -t ed25519 -f secrets/ansible_test_server_key
```

(Enter de două ori la fiecare.) Verifică:

```powershell
Get-ChildItem secrets
```

Trebuie să fie **6 fișiere**:

```
ansible_test_server_key          ansible_test_server_key.pub
jenkins_agent_ssh_key            jenkins_agent_ssh_key.pub
jenkins_ansible_agent_key        jenkins_ansible_agent_key.pub
```

> **Important:** cheile se copiază în imagini la build. Dacă le regenerezi mai târziu, trebuie să rulezi din nou `docker compose up -d --build` și să actualizezi credențialul în Jenkins (aceeași problemă ca „Authentication failed” din lab04).

### Pasul 3. Pornește containerele

```powershell
docker compose up -d --build
docker compose ps
```

Prima dată durează câteva minute (se descarcă Ubuntu, Java, Ansible). La final, toate 4 trebuie să fie **Up**:

```
NAME                 SERVICE              STATUS
ansible-agent        ansible-agent        Up
jenkins-controller   jenkins-controller   Up
ssh-agent            ssh-agent            Up
test-server          test-server          Up
```

📸 *Captură: `docker compose ps` cu cele 4 containere.*

### Pasul 4. Verifică manual conexiunea Ansible → test-server

Înainte de Jenkins, verificăm că „muncitorul-instalator” poate intra pe server cu cheia lui, ca utilizatorul `ansible`:

```powershell
docker exec -u jenkins ansible-agent ssh -i /home/jenkins/.ssh/ansible_test_server_key -o StrictHostKeyChecking=no ansible@test-server "whoami; hostname"
```

Rezultat așteptat:

```
ansible
<id-ul containerului test-server>
```

Și versiunea Ansible:

```powershell
docker exec ansible-agent ansible --version
```

📸 *Captură: ambele comenzi.*

### Pasul 5. Plugin-urile Jenkins

Deschide `http://localhost:8080` și intră cu `admin` (același cont ca în lab04).

**Manage Jenkins → Plugins → Available plugins**, caută și bifează:

- **Docker**
- **Docker Pipeline**
- **GitHub Integration**
- **SSH Agent**

Apasă **Install**, apoi bifează *Restart Jenkins when installation is complete*. După restart, verifică în **Installed plugins** că apar, plus **SSH Build Agents** (din lab04).

📸 *Captură: plugin-urile instalate.*

### Pasul 6. Verifică agentul PHP (ssh-agent1)

**Manage Jenkins → Nodes → ssh-agent1**. Containerul `ssh-agent` e nou, dar cu aceeași cheie, deci ar trebui să se conecteze singur. Dacă e offline: **Launch agent / Relaunch agent**. În *Log* trebuie să apară `Agent successfully connected and online`.

### Pasul 7. Adaugă cheia pentru ansible-agent în Jenkins

Copiază cheia privată în clipboard:

```powershell
Get-Content secrets/jenkins_ansible_agent_key -Raw | Set-Clipboard
```

**Manage Jenkins → Credentials → System → Global credentials → Add Credentials**:

| Câmp | Valoare |
|---|---|
| Kind | SSH Username with private key |
| ID | `jenkins-ansible-agent-key` |
| Username | `jenkins` |
| Private Key | Enter directly → Add → Ctrl+V |
| Passphrase | gol |

**Create**.

📸 *Captură: lista de credențiale (acum sunt două).*

### Pasul 8. Creează nodul ansible-agent1

**Manage Jenkins → Nodes → New Node** → nume `ansible-agent1` → **Permanent Agent** → Create:

| Câmp | Valoare |
|---|---|
| Number of executors | 1 |
| Remote root directory | `/home/jenkins/agent` |
| Labels | `ansible-agent` |
| Usage | Only build jobs with label expressions matching this node |
| Launch method | Launch agents via SSH |
| Host | `ansible-agent` |
| Credentials | `jenkins (jenkins-ansible-agent-key)` |
| Host Key Verification Strategy | Non verifying Verification Strategy |
| Advanced → JavaPath | `/usr/bin/java` |

**Save**. În *Log* trebuie să apară `Agent successfully connected and online`.

📸 *Captură: log-ul nodului `ansible-agent1` + lista de noduri cu ambii agenți online.*

### Pasul 9. Urcă lab05 pe GitHub

Jenkins ia pipeline-urile și playbook-urile **de pe GitHub**, deci fără push nu merge nimic (ca la lab04).

```powershell
cd "D:\Universitate\Anul III\Automation\lab05"
git checkout -b lab05
git add .
git status
```

**Verifică** că în listă **nu** apar `secrets/` și `.env`. Apoi:

```powershell
git commit -m "lab05: Ansible agent, test server, playbooks si pipelines"
git push -u origin lab05
```

### Pasul 10. Creează cele 3 pipeline-uri în Jenkins

Pentru fiecare: **New Item** → nume → **Pipeline** → OK → secțiunea **Pipeline**:

- Definition: **Pipeline script from SCM**
- SCM: **Git**
- Repository URL: `https://github.com/LorikM22/Automation.git`
- Branch Specifier: `*/lab05`
- Script Path: vezi tabelul

| Nume job | Script Path |
|---|---|
| `php-build-and-test` | `lab05/pipelines/php_build_and_test_pipeline.groovy` |
| `ansible-setup-test-server` | `lab05/pipelines/ansible_setup_pipeline.groovy` |
| `php-deploy` | `lab05/pipelines/php_deploy_pipeline.groovy` |

**Save**.

### Pasul 11. Rulează pipeline-urile, în ordine

**1) `php-build-and-test` → Build Now**

În *Console Output* se vede `Running on ssh-agent1`, instalarea cu Composer și testele:

```
OK (10 tests, 13 assertions)
...
Finished: SUCCESS
```

Pe pagina build-ului apare **Test Result** cu cele 10 teste.

📸 *Captură: Console Output (sfârșitul) + Test Result.*

**2) `ansible-setup-test-server` → Build Now**

Se vede `Running on ansible-agent1`, apoi `ansible ... -m ping` → `"ping": "pong"`, apoi fiecare task din playbook:

```
TASK [Instalează Apache2] ............................ changed
TASK [Instalează PHP și extensiile necesare] ......... changed
TASK [Creează virtual host-ul Apache din șablon] ..... changed
...
PLAY RECAP
test-server : ok=17  changed=12  unreachable=0  failed=0
Finished: SUCCESS
```

Acum `http://localhost:8081` arată pagina temporară „Serverul de test este configurat”.

📸 *Captură: PLAY RECAP + pagina temporară în browser.*

**Bonus (merită o captură):** rulează încă o dată același pipeline. De data asta `changed=0` – Ansible a văzut că serverul e deja cum trebuie și nu a mai făcut nimic. Asta se numește **idempotență**.

**3) `php-deploy` → Build Now**

```
TASK [Copiază codul aplicației (src)] ............... changed
TASK [Copiază fișierele publice (public)] ........... changed
TASK [Verifică dacă aplicația răspunde] ............. ok
"msg": "Aplicația funcționează: HTTP 200"
...
<title>PHP App – Calculator (lab05)</title>
Build: 1
Finished: SUCCESS
```

📸 *Captură: Console Output.*

### Pasul 12. Testează aplicația în browser

Deschide **http://localhost:8081**. Apare aplicația „Calculator PHP”:

- secțiunea **Calculator**: `10 ÷ 4 = 2.5`; încearcă și împărțirea la `0` → apare „Împărțirea la zero nu este permisă.” (exact cazul testat de `testDivideByZeroThrowsException`);
- secțiunea **Text**: scrie `Ele fac cafele` → slug `ele-fac-cafele`, palindrom: **da**;
- secțiunea **Server**: versiunea PHP, Apache și numărul build-ului din care s-a făcut deploy.

📸 *Captură: aplicația în browser.*

**Bonus:** schimbă ceva vizibil în `php-app/public/index.php` (de ex. titlul `<h1>`), fă push și rulează doar `php-deploy`. După refresh, modificarea apare în browser, iar „Ultimul deploy” arată noul număr de build.

---

## 3. Configurarea Jenkins Controller

Serviciul din `compose.yaml`:

```yaml
jenkins-controller:
  image: jenkins/jenkins:lts
  container_name: jenkins-controller
  ports:
    - "8080:8080"
    - "50000:50000"
  volumes:
    - jenkins_home:/var/jenkins_home
  networks:
    - jenkins-network
```

- `8080` – interfața web; `50000` – pentru agenții inbound;
- `jenkins_home` are `name: lab04_jenkins_home`, deci se refolosește volumul din lab04 cu toată configurația (setup-ul inițial, parola din `initialAdminPassword` și instalarea plugin-urilor sugerate au fost făcute în lab04);
- plugin-uri noi instalate: **Docker**, **Docker Pipeline**, **GitHub Integration**, **SSH Agent** (pașii 5).

---

## 4. Configurarea agentului SSH

`Dockerfile.ssh_agent` – același ca în lab04:

```dockerfile
FROM jenkins/ssh-agent
RUN apt-get update && apt-get install -y --no-install-recommends \
        php-cli php-xml php-mbstring php-curl \
        unzip git curl ca-certificates \
    && rm -rf /var/lib/apt/lists/*
RUN curl -sS https://getcomposer.org/installer \
    | php -- --install-dir=/usr/local/bin --filename=composer
```

- pornește de la imaginea oficială de agent (are deja SSH și Java);
- adaugă PHP, extensiile pentru PHPUnit și Composer;
- cheia publică vine prin variabila `JENKINS_AGENT_SSH_PUBKEY` din `.env`;
- în Jenkins: credențialul `jenkins-agent-ssh-key` și nodul `ssh-agent1` cu eticheta `php-agent` (din lab04).

---

## 5. Crearea și configurarea agentului Ansible

`Dockerfile.ansible_agent`:

```dockerfile
FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
        ansible openssh-server openssh-client openjdk-21-jre-headless \
        python3 git curl ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /run/sshd

RUN useradd -m -s /bin/bash jenkins \
    && usermod -p '*' jenkins \
    && mkdir -p /home/jenkins/.ssh /home/jenkins/agent

COPY secrets/jenkins_ansible_agent_key.pub /home/jenkins/.ssh/authorized_keys
COPY secrets/ansible_test_server_key /home/jenkins/.ssh/ansible_test_server_key

RUN sed -i 's/\r$//' /home/jenkins/.ssh/authorized_keys /home/jenkins/.ssh/ansible_test_server_key \
    && chown -R jenkins:jenkins /home/jenkins \
    && chmod 700 /home/jenkins/.ssh \
    && chmod 600 /home/jenkins/.ssh/authorized_keys /home/jenkins/.ssh/ansible_test_server_key
...
CMD ["/usr/sbin/sshd", "-D", "-e"]
```

Ce face fiecare parte:

| Ce | De ce |
|---|---|
| `ubuntu:24.04` | cerința lucrării: agent bazat pe Ubuntu |
| `ansible` | programul care rulează playbook-urile |
| `openssh-server` | ca Jenkins să poată intra în agent prin SSH |
| `openjdk-21-jre-headless` | agentul Jenkins este un program Java; fără Java nodul nu pornește |
| `openssh-client` | ca Ansible să poată intra, la rândul lui, pe test-server |
| utilizatorul `jenkins` | cu el se conectează Jenkins; `usermod -p '*'` îl lasă fără parolă, dar nu blocat (altfel SSH îl refuză) |
| `authorized_keys` | **lacătul** pentru cheia lui Jenkins |
| `ansible_test_server_key` | **cheia** cu care Ansible intră pe test-server |
| `chmod 700 / 600` | SSH refuză cheile private pe care le pot citi și alții |
| `sed 's/\r$//'` | elimină terminațiile de linie Windows, dacă fișierele au fost editate pe Windows |

În Jenkins: credențialul `jenkins-ansible-agent-key` (pasul 7) și nodul `ansible-agent1` cu eticheta `ansible-agent` (pasul 8).

---

## 6. Crearea serverului de test

`Dockerfile.test_server`:

```dockerfile
FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
        openssh-server python3 python3-apt sudo ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /run/sshd

RUN useradd -m -s /bin/bash ansible \
    && usermod -p '*' ansible \
    && echo 'ansible ALL=(ALL) NOPASSWD:ALL' > /etc/sudoers.d/ansible \
    && chmod 440 /etc/sudoers.d/ansible \
    && mkdir -p /home/ansible/.ssh

COPY secrets/ansible_test_server_key.pub /home/ansible/.ssh/authorized_keys
...
RUN sed -i 's/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config \
    && sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/' /etc/ssh/sshd_config

CMD ["/bin/bash", "-c", "if [ -x /usr/sbin/apache2 ]; then service apache2 start; fi; exec /usr/sbin/sshd -D -e"]
```

- serverul pornește **aproape gol**: doar SSH, Python și sudo. Apache și PHP **nu** sunt în Dockerfile – le instalează Ansible. Asta e ideea lucrării: serverul se configurează prin playbook, nu de mână;
- `python3` și `python3-apt` – Ansible execută pe server mici programe Python; modulul `apt` are nevoie de `python3-apt`;
- utilizatorul `ansible` cu `sudo` fără parolă – Ansible intră ca `ansible` și devine root doar când instalează pachete (`become: true`);
- SSH doar cu chei, fără parole și fără login direct ca root;
- `CMD`: la repornirea containerului, dacă Apache a fost deja instalat de Ansible, îl pornește din nou;
- în `compose.yaml`, portul `8081:80` – site-ul se deschide la `http://localhost:8081` (8080 e ocupat de Jenkins).

---

## 7. Playbook-urile Ansible

### 7.1. Inventarul `ansible/hosts.ini`

**Inventarul** este „agenda” Ansible: lista serverelor și cum se ajunge la ele.

```ini
[test_servers]
test-server ansible_host=test-server

[test_servers:vars]
ansible_user=ansible
ansible_port=22
ansible_ssh_private_key_file=/home/jenkins/.ssh/ansible_test_server_key
ansible_ssh_common_args='-o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null'
ansible_python_interpreter=/usr/bin/python3
```

- `[test_servers]` – un grup de servere (aici unul singur). Dacă am avea 5 servere de test, le-am scrie pe 5 rânduri, iar playbook-ul ar rula pe toate;
- `ansible_host=test-server` – adresa (numele containerului în rețeaua Docker);
- `ansible_user=ansible` – intră ca utilizatorul `ansible`, cum cere lucrarea;
- `ansible_ssh_private_key_file` – cu ce cheie;
- `StrictHostKeyChecking=no` – nu întreabă „Are you sure you want to continue connecting?” (acceptabil în laborator).

### 7.2. `ansible/setup_test_server.yml`

Un playbook este o listă de **task-uri**. Fiecare task spune **cum trebuie să fie** serverul, nu „ce comandă să rulezi”. De exemplu, `apt: name=apache2 state=present` înseamnă „Apache trebuie să fie instalat”: dacă lipsește, Ansible îl instalează; dacă există deja, nu face nimic.

```yaml
- name: Configurarea serverului de test
  hosts: test_servers   # pe ce servere (grupul din hosts.ini)
  become: true          # cu drepturi de root (sudo)
```

**Partea 1 – Apache2**

| Task | Ce face |
|---|---|
| Actualizează lista de pachete | `apt update` (cel mult o dată pe oră – `cache_valid_time`) |
| Instalează Apache2 | modulul `apt`, `state: present` |
| Setează ServerName | creează `servername.conf` cu `ServerName localhost`, ca Apache să nu mai afișeze avertismentul *Could not reliably determine the server's fully qualified domain name* |
| Activează servername / rewrite | `a2enconf`, `a2enmod`; `creates:` face task-ul idempotent – nu rulează dacă fișierul există deja |

**Partea 2 – PHP și extensii**

| Task | Ce face |
|---|---|
| Instalează PHP | `php`, `libapache2-mod-php` (legătura Apache–PHP), `php-cli`, `php-mbstring`, `php-xml`, `php-curl` |
| Află versiunea PHP | `register:` salvează rezultatul (ex. `8.3`) într-o variabilă, ca să știm calea spre `php.ini` |
| Configurează php.ini | modulul `lineinfile` modifică rânduri: `display_errors = On`, `date.timezone = Europe/Chisinau`, `memory_limit = 256M` |

**Partea 3 – Virtual host pentru proiect**

| Task | Ce face |
|---|---|
| Creează folderul proiectului | `/var/www/php-app/public`, proprietar `www-data` (utilizatorul Apache) |
| Pagină temporară | un `index.php` simplu; `force: false` – nu suprascrie aplicația dacă a fost deja instalată |
| Virtual host din șablon | modulul `template` ia `templates/php-app.conf.j2` și înlocuiește `{{ app_root }}` cu `/var/www/php-app` |
| a2ensite / a2dissite | activează site-ul nostru, dezactivează pagina implicită Apache |
| configtest | `apache2ctl configtest` – verifică sintaxa înainte să meargă mai departe |
| Pornește Apache | dacă nu rulează |

Șablonul virtual host-ului (`php-app.conf.j2`):

```apache
<VirtualHost *:80>
    DocumentRoot {{ app_root }}/public
    <Directory {{ app_root }}/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/{{ app_name }}_error.log
    CustomLog ${APACHE_LOG_DIR}/{{ app_name }}_access.log combined
</VirtualHost>
```

Un **virtual host** îi spune lui Apache: „cererile pe portul 80 se servesc din folderul `/var/www/php-app/public`”. `-Indexes` – dacă nu există `index.php`, nu afișează lista fișierelor din folder.

**Handler-ul**

```yaml
handlers:
  - name: Reload Apache
    ansible.builtin.command: apache2ctl graceful
```

Un **handler** rulează doar dacă un task l-a „anunțat” (`notify`) și doar o singură dată, la final. **Exemplu:** dacă 5 task-uri schimbă configurația Apache, Apache se reîncarcă o singură dată, nu de 5 ori. Dacă nimic nu s-a schimbat, nu se reîncarcă deloc.

### 7.3. `ansible/deploy_php_app.yml`

| Task | Ce face |
|---|---|
| Copiază `src/` | modulul `copy` urcă clasele PHP în `/var/www/php-app/src/` |
| Copiază `public/` | urcă `index.php` în `/var/www/php-app/public/` |
| version.txt | scrie numărul build-ului Jenkins și data deploy-ului (se văd pe pagină) |
| Verifică aplicația | modulul `uri` face o cerere HTTP la `http://localhost/` și dă eroare dacă răspunsul nu e 200 sau nu conține „Calculator” |

Pe server ajung doar `src/` și `public/` – testele și `composer.json` nu sunt necesare pentru rulare.

---

## 8. Pipeline-urile Jenkins

Toate trei folosesc `skipDefaultCheckout(true)` și au o etapă separată **Clone repository** (`checkout scm`), cum cere lucrarea: clonarea se vede ca pas distinct. `timestamps()` adaugă ora la fiecare rând din log.

### 8.1. `php_build_and_test_pipeline.groovy` (agent `php-agent`)

| Etapă | Comandă |
|---|---|
| Clone repository | `checkout scm` |
| Install dependencies | `composer install` în `lab05/php-app` |
| Run unit tests | `phpunit --log-junit build/junit.xml --testdox-text build/testdox.txt` |
| Report test results | `junit` (graficul Test Result), `archiveArtifacts` (rapoartele se pot descărca), afișarea `testdox.txt` |

Dacă un test pică, blocul `post { failure { junit ... } }` publică totuși raportul, ca să se vadă care test a picat.

### 8.2. `ansible_setup_pipeline.groovy` (agent `ansible-agent`)

| Etapă | Comandă |
|---|---|
| Clone repository | `checkout scm` |
| Check connection | `ansible -i ansible/hosts.ini test_servers -m ping` – verifică SSH + Python pe server |
| Run Ansible playbook | `ansible-playbook -i ansible/hosts.ini ansible/setup_test_server.yml` |

### 8.3. `php_deploy_pipeline.groovy` (agent `ansible-agent`)

| Etapă | Comandă |
|---|---|
| Clone repository | `checkout scm` |
| Copy files to test server | `ansible-playbook -i ansible/hosts.ini ansible/deploy_php_app.yml` |
| Verify deployment | `curl http://test-server/` și `curl http://test-server/version.txt` |

Configurarea proiectului pe server (proprietar `www-data`, drepturi `0644`/`0755`, `version.txt`) se face tot în playbook.

---

## 9. Răspunsuri la întrebări

### Care sunt avantajele utilizării Ansible pentru configurarea serverelor?

- **Agentless** – pe server nu trebuie instalat nimic special, doar SSH și Python. Pe test-server n-am instalat niciun „agent Ansible”.
- **Declarativ** – descrii *cum trebuie să arate* serverul („Apache instalat”), nu *pașii* de executat.
- **Idempotent** – poți rula același playbook de oricâte ori; face doar ce lipsește. La a doua rulare a `setup_test_server.yml` rezultatul este `changed=0`.
- **Reproductibil** – același playbook produce același server de fiecare dată. Dacă serverul de test se strică, îl recreezi în câteva minute.
- **Scalabil** – adaugi servere în `hosts.ini`, iar playbook-ul rulează pe toate în paralel.
- **Simplu de citit** – YAML, fără programare; playbook-ul servește și ca documentație a serverului.
- **Infrastructure as Code** – configurația stă în Git: se vede cine a schimbat ce și se poate reveni la o versiune anterioară.
- **Multe module gata făcute** și integrare ușoară în Jenkins (o simplă comandă `ansible-playbook`).

### Ce alte module Ansible există pentru gestionarea configurației?

Module folosite în lucrare: `apt`, `copy`, `file`, `template`, `lineinfile`, `command`, `uri`, `debug`, `ping`.

Alte module utile:

| Modul | La ce folosește |
|---|---|
| `ansible.builtin.service` / `systemd` | pornire, oprire, activare servicii la boot |
| `ansible.builtin.user` / `group` | creare utilizatori și grupuri |
| `ansible.builtin.package` / `yum` / `dnf` | instalare pachete independent de distribuție / pe Red Hat |
| `ansible.builtin.git` | clonarea unui repository direct pe server |
| `ansible.builtin.blockinfile` | inserarea unui bloc de text într-un fișier |
| `ansible.builtin.replace` | înlocuire după expresie regulată |
| `ansible.builtin.get_url` / `unarchive` | descărcare și dezarhivare de fișiere |
| `ansible.builtin.cron` | sarcini programate |
| `ansible.posix.synchronize` | copiere rapidă cu rsync |
| `ansible.posix.authorized_key` | gestionarea cheilor SSH |
| `ansible.posix.firewalld`, `community.general.ufw` | reguli de firewall |
| `community.general.apache2_module` | activarea modulelor Apache |
| `community.mysql.mysql_db` / `mysql_user` | baze de date și utilizatori MySQL |
| `community.docker.docker_container` | gestionarea containerelor Docker |

### Ce probleme au apărut la crearea playbook-ului și cum au fost rezolvate?

1. **`python3-apt must be installed`.** La prima rulare, task-ul `apt` a eșuat cu mesajul `python3-apt must be installed and visible from /usr/bin/python3`. Modulul `apt` din Ansible folosește biblioteca Python `python3-apt` de pe server, care nu există într-o imagine Ubuntu minimală. **Soluție:** am adăugat `python3-apt` în `Dockerfile.test_server`.

2. **Nu există systemd în container.** Într-un container Docker nu rulează `systemd`, deci `systemctl restart apache2` nu funcționează. **Soluție:** Apache este pornit cu `service apache2 start`, iar reîncărcarea se face în handler cu `apache2ctl graceful`. În plus, `CMD`-ul serverului pornește Apache la repornirea containerului.

3. **Task-urile cu `command` nu erau idempotente.** `a2ensite`, `a2enmod`, `a2dissite` sunt comenzi simple, iar Ansible nu știe dacă au schimbat ceva, deci le-ar raporta mereu ca `changed` și ar reîncărca Apache inutil. **Soluție:** argumentele `creates:` / `removes:` (task-ul rulează doar dacă fișierul lipsește / există) și `changed_when: false` pentru verificări. Rezultat: a doua rulare dă `changed=0`.

4. **Calea spre php.ini depinde de versiunea PHP** (`/etc/php/8.3/...` sau alta). **Soluție:** versiunea se află la rulare (`php -r ...`, salvată cu `register`) și se folosește în cale: `/etc/php/{{ php_version.stdout }}/apache2/php.ini`.

5. **Pagina temporară ar fi șters aplicația.** La o nouă rulare a playbook-ului de configurare, `index.php` temporar ar fi suprascris aplicația instalată. **Soluție:** `force: false` – fișierul se creează doar dacă nu există.

6. **Conectarea SSH: chei și utilizatori.** Un utilizator creat cu `useradd` fără parolă este „blocat”, iar SSH îl poate refuza chiar și cu o cheie corectă; în plus, SSH refuză cheile private cu drepturi prea largi, iar cheile create pe Windows pot avea terminații de linie CRLF. **Soluție:** `usermod -p '*'`, `chmod 600`/`700` și `sed 's/\r$//'` în Dockerfile-uri; în inventar – `StrictHostKeyChecking=no`, ca prima conectare să nu aștepte confirmare.

7. **Portul 8080 ocupat.** Jenkins folosește deja 8080, așa că serverul de test este publicat pe `8081:80`.

---

## 10. Concluzii

Am construit un lanț complet de automatizare: Jenkins testează codul PHP pe un agent, apoi, printr-un al doilea agent cu Ansible, configurează un server Ubuntu gol (Apache, PHP, virtual host) și instalează aplicația pe el. Totul este descris în fișiere aflate în Git (Dockerfile-uri, playbook-uri, pipeline-uri), deci întregul mediu poate fi recreat oricând cu câteva comenzi, iar rezultatul se vede în browser la `http://localhost:8081`.
