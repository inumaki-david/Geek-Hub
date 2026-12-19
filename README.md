# Geek Hub - Sistema de Gestão para uma Locadora

O **Geek Hub** é uma aplicação web desenvolvida em PHP com foco no gerenciamento de uma locadora de filmes, jogos, mangás e produtos do universo geek. O sistema foi criado com o objetivo de facilitar e padronizar o processo de cadastro e controle dos itens disponíveis para aluguel/empréstimo, oferecendo uma interface simples, organizada e eficiente para os funcionários da locadora.

A plataforma permite realizar operações essenciais de gerenciamento, como cadastro, listagem, edição e exclusão de registros, utilizando o conceito de CRUD integrado a um banco de dados PostgreSQL. Dessa forma, o sistema auxilia no controle das informações dos produtos e usuários, tornando o atendimento mais rápido, prático e organizado.

---

## Como Executar o Projeto Localmente

Para rodar este projeto na sua máquina, será necessário ter instalado um ambiente de servidor local (**PHP**) e o banco de dados **PostgreSQL**.

### Pré-Requisitos 
* **PHP** (v7.4 ou superior) habilitado com a extensão `pdo_pgsql`.
* **PostgreSQL** instalado e a rodar na porta `5432` (padrão).
* **Git** instalado na máquina.

### Passo 1: Clonar o Repositório

Abra o terminal e execute:
```bash
# Clone este repositório
git clone https://github.com/inumaki-david/Geek-Hub.git

# Acesse a pasta do projeto
cd geek-hub
```

### Passo 2: Configurar o Banco de Dados (Restore do Dump)

O projeto já conta com um ficheiro de dump (`.sql`) com toda a estrutura das tabelas (e possivelmente dados iniciais) localizado na pasta `/db/`. Siga os passos abaixo para recriar o banco no seu PostgreSQL:

* 1 - Abra o terminal (Prompt de Comando ou PowerShell).

* 2 - Conecte-se ao PostgreSQL usando o seu usuário principal (geralmente `postgres`): 
```
psql -U postgres
```
* 3 - Se o banco de dados já existir de testes anteriores, apague-o e crie um novo para evitar conflitos de tabelas. Dentro do terminal interativo do `psql`, digite:
```
DROP DATABASE IF EXISTS geekhub_db;
CREATE DATABASE geekhub_db;
\q
```
* 4 - Navegue para a pasta `db` do projeto clonado e restaure o banco de dados executando o seguinte comando:
```bash
# Supondo que você esteja na raiz do projeto clonado
cd db

# Restaura o banco de dados 
psql -U postgres -d geekhub_db -f dump_geekhub.sql

# Volte para a raiz do projeto
cd ..
```

### Passo 3: Configurar a Conexão no PHP

* 1 - Na raiz do projeto, abra o ficheiro `connect.php`.

* 2 - Altere as credenciais para corresponderem às do seu ambiente local PostgreSQL:
```php
$host = 'localhost';
$port = '5432';
$dbname = 'geekhub_db'; // O mesmo nome que criou no Passo 2
$user = 'postgres'; // O seu usuário do PostgreSQL
$password = 'sua_senha_aqui'; // A sua senha do PostgreSQL
```

### Passo 4: Acessar a Aplicação

Com o banco de dados configurado, inicie o servidor embutido do PHP.
Certifique-se de que o seu terminal está na raiz do projeto e execute:
```bash
php -S 0.0.0.0:3007
```
O servidor estará ativo! Agora, basta abrir o seu navegador de preferência e acessar:
```
http://localhost:3007
```

### Passo 5: Informações de Entrada
Utilize essas informações para entrar no sistema.

**E-mail**: `davi@geekhub.com` 
**Senha**: `1234`

---

## Estrutura de Pastas e Arquivos

### Descrição Resumida

O **Geek Hub** é organizado em **módulos por pasta**: cada pasta reúne as telas de uma área do negócio (acervo, membros, empréstimos, reservas...). Todas as páginas PHP seguem o mesmo padrão: abrem a sessão, incluem `connect.php` (que já carrega o `helpers.php`), validam o login e o perfil, processam o formulário (POST) e, por fim, incluem `header.php` e `footer.php` para montar a tela. O visual (incluindo o layout responsivo) fica centralizado no `header.php`.

### Árvore de Diretórios

```text
Geek-Hub/
├── index.php                      # Tela inicial: painel do usuário, dashboard (indicadores e gráficos) e ações rápidas
├── login.php                      # Autenticação: senha criptografada, bloqueio por tentativas e sessão segura
├── header.php                     # Cabeçalho comum: menu, avatar, contador de atrasos e todo o CSS compartilhado (inclui o responsivo)
├── footer.php                     # Rodapé comum e carregamento dos scripts (jQuery e Select2)
├── connect.php                    # Conexão PDO com o PostgreSQL, fuso horário e a função registrarLog() da auditoria
├── helpers.php                    # Funções compartilhadas: CSRF, paginação, configurações, WhatsApp, CSV, avatar, reservas, e-mail e limite de dias
├── README.md                      # Documentação do projeto (este arquivo)
├── CHANGELOG.md                   # Histórico das versões e alterações
├── .gitignore                     # Ignora uploads/perfis/ (fotos dos usuários são dados pessoais)
│
├── assets/                        # Imagens fixas da interface
│   ├── background.svg             #   Papel de parede
│   ├── logo.svg                   #   Logo do menu
│   └── logo-login.svg             #   Logo da tela de login
│
├── auditoria/
│   └── relatorio_logs.php         # Relatório de auditoria: filtros, valores em destaque e exportação CSV (somente Gerente)
│
├── configuracoes/
│   └── configuracoes.php          # Parâmetros do sistema: multa, limite de dias de aluguel, renovações e prazo de retirada (somente Gerente)
│
├── db/                            # Banco de dados (PostgreSQL)
│   ├── dump_geekhub.sql           #   Dump completo (estrutura + dados de exemplo): é o arquivo usado na instalação
│   ├── dump_geekhub2.sql          #   Cópia idêntica do dump
│   ├── comando_postgres.sql       #   Script da estrutura inicial das tabelas (versão original, anterior às reservas e configurações)
│   └── Untitled-1.pgsql           #   Rascunho de consultas SQL (não é usado pelo sistema)
│
├── docs/
│   └── screenshots/               # Capturas de tela exibidas no README (lista de nomes em LEIAME.md)
│
├── emprestimos/                   # Aluguéis e devoluções
│   ├── listar_emprestimos.php     #   Listagem com filtros, paginação, exportação CSV e botão de renovar
│   ├── novo_emprestimo.php        #   Novo empréstimo (valida estoque, membro ativo, fila de reservas e limite de dias)
│   ├── devolucao.php              #   Recibo e devolução (multa recalculada no servidor)
│   ├── renovar.php                #   Renovação do prazo (apenas processa o POST)
│   └── atrasos.php                #   Atrasos com filtros e cobrança pelo WhatsApp
│
├── membros/                       # Clientes da locadora
│   ├── listar_membros.php         #   Listagem com busca (nome, CPF ou e-mail), paginação e exportação CSV
│   ├── cadastrar_membro.php       #   Cadastro (nome, CPF, telefone e e-mail validado)
│   ├── editar_membro.php          #   Edição dos dados e do status (ativo/inativo)
│   ├── excluir_membro.php         #   Exclusão com confirmação por senha
│   └── perfil_membro.php          #   Histórico de empréstimos e reservas do membro
│
├── produtos/                      # Acervo (filmes, jogos, mangás e outros)
│   ├── listar.php                 #   Listagem com filtros, paginação e exportação CSV
│   ├── cadastrar.php              #   Cadastro com upload da capa
│   ├── editar.php                 #   Edição do produto e da capa
│   ├── excluir.php                #   Baixa de estoque/exclusão com confirmação por senha
│   └── perfil_produto.php         #   Histórico do título e lista de espera
│
├── relatorios/
│   └── receita.php                # Receita e multas por período, com exportação CSV (somente Gerente)
│
├── reservas/                      # Lista de espera de títulos indisponíveis
│   ├── listar_reservas.php        #   Fila, situação e prazo de retirada de cada reserva
│   ├── nova_reserva.php           #   Nova reserva (só títulos sem estoque e emprestados no momento)
│   ├── avisar_reserva.php         #   Aviso pelo WhatsApp com confirmação; só então o prazo de retirada começa a contar
│   └── cancelar_reserva.php       #   Cancelamento com confirmação por senha
│
├── usuarios/                      # Funcionários do sistema
│   ├── listar_usuarios.php        #   Listagem de usuários (somente Gerente)
│   ├── cadastrar_usuario.php      #   Cadastro de usuário e perfil de acesso
│   ├── editar_usuario.php         #   Edição, bloqueio e reativação de acesso
│   ├── excluir_usuario.php        #   Confirmação do bloqueio/reativação por senha
│   └── meu_perfil.php             #   Dados, senha e foto de perfil do usuário logado
│
└── uploads/                       # Arquivos enviados pelos usuários
    ├── capas/                     #   Capas dos produtos
    └── perfis/                    #   Fotos de perfil (usuario_<id>.jpg/png/webp), ignorada pelo Git
```

---

## Especificação de Requisitos de Software
Especificação de Requisitos de Software (ERS)  
Estrutura Baseada na ISO/IEC/IEEE 29148:2018

## 1. Introdução

#### 1.1 Escopo do Sistema
Este documento define os requisitos para a aplicação **Geek Hub** que tem como escopo o gerenciamento básico de uma locadora geek por meio de uma aplicação web. A plataforma será responsável pelo controle dos itens disponíveis no acervo, permitindo operações de cadastro, consulta, atualização e remoção de registros.  

O sistema também permitirá o gerenciamento de empréstimos, possibilitando consultar a disponibilidade de produtos e registrar informações relacionadas aos usuários da locadora. Entre os itens gerenciados estão filmes, jogos, mangás e outros produtos do universo geek.  

A aplicação será desenvolvida utilizando **PHP** para o back-end e **PostgreSQL** para o armazenamento dos dados, oferecendo uma estrutura organizada e funcional para auxiliar no controle das operações da locadora.

#### 1.2 Propósito
O projeto Geek Hub tem como propósito desenvolver uma aplicação web capaz de auxiliar no gerenciamento de uma locadora geek, tornando o controle de itens e empréstimos mais prático, organizado e eficiente.  

Além disso, o sistema busca aplicar na prática conceitos de desenvolvimento web, integração com banco de dados e operações CRUD utilizando PHP e PostgreSQL.

---

## 2. Descrição Global

#### 2.1 Prototipagem Figma - Média Fidelidade

[Prototipagem Figma](https://www.figma.com/design/i6kSmnOXzrAJUnJAjW2FNw/Prototipagem---Geek-Hub?node-id=0-1&t=ekYmz7CDrs0KIXR7-1)

#### 2.2 Funções do Sistema
O sistema deve realizar as seguintes funções principais:
* Cadastrar funcionários/gerentes da locadora.
* Realizar o login de funcionários/gerentes da locadora.
* Cadastrar novos títulos/produtos disponíveis.
* Consultar todos os títulos/produtos disponíveis.
* Realizar o empréstimo dos títulos/produtos.
* Alterar o estado do título/produto, se está disponível ou não.
* Deletar um título/produto com sistema de verificação.
* Cadastrar novos membros (clientes).
* Alterar o estado do membro, se está ativo ou não (se possui algum empréstimo ou não).
* Consultar todos os membros cadastrados.
* Deletar membros com sistema de verificação.
* Bloquear e Reativar o acesso de funcionários ao sistema.
* Registar automaticamente um log de auditoria para ações críticas (cadastro, edição, exclusão e empréstimos).
* Consultar painel de auditoria de logs (exclusivo para Gerentes).
* Exportar os logs de auditoria em arquivo CSV (todos ou apenas os filtrados), exclusivo para Gerentes.
* Exibir um dashboard com empréstimos em andamento, atrasados, itens mais alugados e receita do mês.
* Alertar sobre empréstimos atrasados no menu e cobrar o cliente pelo WhatsApp com mensagem pronta.
* Exportar empréstimos, membros e acervo em CSV, e consultar a receita e as multas por período (Gerentes).
* Renovar empréstimos dentro das regras definidas (prazo, limite de renovações e fila de espera).
* Consultar o histórico de empréstimos de cada membro e de cada título do acervo.
* Reservar títulos indisponíveis, mantendo uma lista de espera por ordem de chegada.
* Configurar a taxa fixa de multa e as regras de renovação (Gerentes).
* Navegar pelas listagens com paginação.
* Enviar uma foto de perfil (sem foto, o sistema mostra um avatar com as iniciais do nome e sobrenome).
* Avisar o cliente pelo WhatsApp quando um título reservado ficar disponível e confirmar o aviso: o prazo para retirada (padrão: 3 dias) só começa a contar depois da confirmação, e as reservas vencidas são canceladas automaticamente.
* Ver a saudação (Bom dia, Boa tarde, Boa noite) de acordo com o horário local do usuário.

#### 2.3 Características dos Usuários
| Usuário | Descrição |
| :--- | :--- | 
| **Gerente (Adm)** | Usuário que possui total acesso ao sistema, pode realizar todas as operações de consulta e cadastro e exclusão de títulos/produtos disponíveis, porém precisa autenticar e confirmar com sua senha de adm. |
| **Funcionário Comum** | Usuário não possui acesso livre a todas as operações do sistema. Pode realizar cadastro e consulta porém não pode realizar a exclusão de nenhum título/produto. |

---

## 3. Requisitos do Sistema 

### 3.1 Requisitos Funcionais

#### Módulo de Acesso e Segurança
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RF01** | Autenticação de Utilizadores | O sistema deve possuir uma tela de login para validar as credenciais de acesso, identificando se o utilizador logado é um "Gerente (Adm)" ou um "Funcionário Comum". | Alta |
| **RF02** | Cadastro de Colaboradores | O sistema deve possuir uma interface que permita o registo de novos gerentes e funcionários no banco de dados. | Alta |
| **RF03** | Controle de Permissões de Exclusão | O sistema deve bloquear o acesso à função de exclusão de produtos/títulos para os utilizadores com o perfil de "Funcionário Comum". | Alta |
| **RF04** | Verificação Administrativa | O sistema deve exigir a confirmação explícita da senha do "Gerente (Adm)" antes de concluir qualquer operação de exclusão no sistema. | Alta |
---
#### Módulo de Gestão de Acervo 
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RF05** | Cadastro de Produtos | O sistema deve fornecer um formulário para inserir novos títulos no acervo (filmes, jogos, mangás e outros produtos geeks, a quantidade de um mesmo produto que será cadastrado) e um campo de upload para anexar a capa promocional (imagem) do produto. | Alta |
| **RF06** | Consulta de Produtos | O sistema deve listar todos os títulos e produtos cadastrados, permitindo a leitura e visualização de todas as informações do acervo e exibir a imagem da capa/produto em miniatura juntamente com a leitura de todas as informações do acervo. | Alta |
| **RF07** | Alteração de Status do Produto | O sistema deve permitir a atualização do estado do produto, indicando claramente se a sua situação atual é "Disponível" ou "Indisponível". | Alta |
| **RF08** | Exclusão Segura de Produtos | O sistema deve permitir a remoção de um título do banco de dados (e do arquivo físico de imagem) mediante um sistema de verificação (confirmação em duas etapas) para evitar apagamentos acidentais. | Alta |
---
#### Módulo de Gestão de Clientes e Empréstimos
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RF09** | Cadastro de Membros | O sistema deve permitir o registo de novos membros (clientes) que irão frequentar a locadora. | Média | 
| **RF10** | Consulta de Membros | O sistema deve listar todos os membros cadastrados na plataforma para fácil visualização por parte dos funcionários. | Média |
| **RF11** | Atualização de Status do Membro | O sistema deve possuir a capacidade de alterar o estado do membro (ex: Ativo ou Inativo), com base na regra de negócio que verifica se ele possui ou não um empréstimo em andamento. | Média | 
| **RF12** | Exclusão Segura de Membros | O sistema deve permitir apagar o registo de um membro do banco de dados, utilizando também um sistema de verificação e confirmação de segurança. | Média | 
| **RF13** | Registo de Empréstimo | O sistema deve disponibilizar uma funcionalidade que permita realizar e gravar o empréstimo de um produto específico para um membro cadastrado. | Alta |
---
#### Módulo de Empréstimo 
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RF14** | Controle de Datas | O sistema deve registrar automaticamente a *data_inicio* (data e hora atuais do momento do aluguel) e permitir que o funcionário defina a *data_fim_prevista* (quando o cliente promete devolver). | Média |
| **RF15** | Definição de Valor da Diária | O sistema deve associar um valor financeiro de diária ao empréstimo (lançamentos podem ter diárias mais caras que itens de catálogo antigo). | Média |
| **RF16** | Registro de Devolução | O sistema deve possuir uma tela ou botão para registrar a "Devolução", capturando a *data_devolucao*. | Média |
| **RF17** | Cálculo Automático de Multa e Total | No momento da devolução, o sistema deve calcular o valor total a ser pago (Dias alugados $\times$ Valor da diária) e somar uma multa caso a *data_devolucao* seja maior que a *data_fim_prevista*. | Média |
---
#### Módulo de Auditoria e Gestão de Usuários
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RF18** | Rastreio de Ações (Logs) | O sistema deve gravar automaticamente um log com a ação, descrição (com nomes), data/hora e o autor de qualquer operação de escrita (CRUD) no banco. | Alta |
| **RF19** | Painel de Auditoria | O sistema deve fornecer um painel exclusivo para o Gerente consultar e filtrar (por data, usuário ou palavra-chave) os logs de ações do sistema. | Alta |
| **RF20** | Bloqueio de Usuários | O sistema deve permitir que um Gerente inative/bloqueie o acesso de outros funcionários sem excluí-los do banco de dados. | Alta |
| **RF21** | Exportação de Logs em CSV | O sistema deve permitir que o Gerente exporte os logs de auditoria em um arquivo CSV, podendo baixar todos os registros ou apenas os que correspondem aos filtros aplicados (palavra-chave, funcionário e período). O arquivo deve conter o ID, a data, a hora, o funcionário, a ação e os detalhes de cada log. | Média |

#### Módulo de Operação Avançada e Relatórios
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RF22** | Dashboard | A tela inicial deve exibir indicadores de empréstimos em andamento, vencendo hoje, atrasados e reservas aguardando, além de gráficos dos itens mais alugados e (para o Gerente) da receita dos últimos 6 meses. | Média |
| **RF23** | Alerta de Atrasos e Cobrança | O menu deve mostrar um contador de empréstimos atrasados e uma tela dedicada com a multa atual de cada um, com botão que abre o WhatsApp do membro (link `wa.me`) com a mensagem de cobrança já preenchida. | Alta |
| **RF24** | Exportação de Empréstimos, Membros e Acervo | O Gerente deve poder exportar em CSV as listagens de empréstimos, membros e acervo, respeitando os filtros aplicados na tela. | Média |
| **RF25** | Relatório de Receita e Multas | O Gerente deve poder consultar, por período de devolução, o total recebido, o valor dos aluguéis, as multas e a lista de devoluções, com opção de exportar em CSV. | Média |
| **RF26** | Renovação de Empréstimo | O sistema deve permitir prorrogar o prazo de um empréstimo em andamento, respeitando as regras da RN14. | Média |
| **RF27** | Histórico de Membros e Produtos | O sistema deve exibir o perfil de cada membro (empréstimos, atrasos, multas) e de cada produto (quantas vezes saiu, quem alugou, fila de espera). | Média |
| **RF28** | Reservas / Lista de Espera | O sistema deve permitir reservar títulos indisponíveis, listar a fila por ordem de chegada, avisar o membro (WhatsApp) quando chegar sua vez, convertê-la em empréstimo e cancelá-la (o cancelamento exige a confirmação da senha de quem está logado). | Média |
| **RF29** | Configurações do Sistema | O Gerente deve poder alterar a taxa fixa de multa, o limite máximo de dias de aluguel, o máximo de renovações, os dias acrescentados em cada renovação e o prazo de retirada de um título reservado. | Média |
| **RF30** | Paginação | As listagens (acervo, membros, empréstimos, usuários, auditoria, reservas, atrasos e históricos) devem ser paginadas, mantendo os filtros ao trocar de página. | Média |
| **RF31** | Foto de Perfil | Cada usuário deve poder enviar, trocar e remover a sua foto de perfil (JPG, PNG ou WEBP, até 2 MB) em "Meu Perfil". Sem foto, o sistema deve exibir automaticamente um avatar com as iniciais do nome e do sobrenome. O avatar aparece no menu, no painel inicial e na lista de usuários. | Baixa |
| **RF32** | Saudação pelo Horário Local | O painel inicial deve saudar o usuário conforme o horário local do aparelho: "Bom dia" (05h às 11h59), "Boa tarde" (12h às 17h59) e "Boa noite" (18h às 04h59). | Baixa |
| **RF33** | Aviso de Reserva com Confirmação | Quando um título reservado ficar disponível, o sistema deve sinalizar o cliente que é o próximo a ser avisado e oferecer uma tela com a mensagem de WhatsApp pronta. O sistema deve perguntar explicitamente se o funcionário já avisou o cliente pelo WhatsApp; somente após a confirmação ("Sim, já avisei") o prazo de retirada começa a contar. | Alta |
| **RF34** | Cancelamento Automático de Reservas Vencidas | Passado o prazo de retirada (padrão: 3 dias, ajustável pelo Gerente) sem que o empréstimo seja feito, a reserva deve ser cancelada automaticamente, registrada na auditoria (como ação do "Sistema") e o próximo da fila deve ser sinalizado como o próximo a ser avisado. | Alta |
| **RF35** | E-mail do Membro | O cadastro e a edição de membros devem ter o campo e-mail, com validação de formato (nome@dominio.com) e verificação de unicidade (dois membros não podem ter o mesmo e-mail, sem diferenciar maiúsculas de minúsculas). O e-mail é obrigatório no cadastro; membros antigos, sem e-mail, podem ser completados na edição. O e-mail aparece na listagem, no perfil e na exportação CSV, e pode ser usado na busca de membros. | Média |
| **RF36** | Limite de Dias de Aluguel | O Gerente deve poder definir o número máximo de dias de um aluguel. O sistema deve impedir novos empréstimos (e renovações) cujo período ultrapasse esse limite, exibindo uma mensagem clara com o limite e a data máxima de devolução permitida. | Alta |
---

### 3.2 Requisitos Não Funcionais

#### Módulo de Ambiente e Arquitetura
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RNF01** | Tecnologias Base | O back-end do sistema deve ser desenvolvido estritamente na linguagem **PHP** e utilizar o SGBD **PostgreSQL** para o armazenamento de dados. | Alta |
| **RNF02** | Padrão de Arquitetura | O sistema deve ser estruturado de forma organizada, separando responsabilidades de conexão e utilizando o padrão CRUD (Create, Read, Update, Delete) para as operações no banco. | Alta |
| **RNF03** | Compatibilidade Web | A aplicação deve ser acessível através de navegadores web modernos (Google Chrome, Firefox, Edge) sem a necessidade de instalação de software adicional nas máquinas da locadora. | Alta |
---
#### Módulo de Segurança e Integridade
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RNF04** | Proteção de Banco de Dados | A comunicação entre o PHP e o PostgreSQL deve ser feita obrigatoriamente utilizando a extensão **PDO** (PHP Data Objects) com Prepared Statements, para evitar ataques de injeção de SQL (SQL Injection). | Alta | 
| **RNF05** | Criptografia de Senhas | As senhas dos usuários ("Gerente" e "Funcionário Comum") nunca devem ser salvas em texto limpo. O sistema deve utilizar algoritmos de hash seguros nativos do PHP (como o *password_hash()*) antes de gravá-las no banco. | Alta |
| **RNF06** | Gestão de Sessões | O controle de acesso e a diferenciação entre os perfis de usuário (Gerente e Funcionário) devem ser gerenciados através do uso seguro de sessões do PHP (*$_SESSION*). | Alta |
---
#### Módulo de Usabilidade e Desempenho
| ID | Título | Descrição | Prioridade |
| :--- | :--- | :--- | :--- |
| **RNF07** | Interface Intuitiva | A interface gráfica (HTML/CSS) deve ser simples, limpa e padronizada, garantindo que os funcionários consigam operar o sistema (cadastros e empréstimos) com o mínimo de treinamento prévio. | Média |
| **RNF08** | Processamento Seguro de Imagens | O upload de capas de produtos deve restringir rigorosamente os formatos de arquivo permitidos (ex: JPG, PNG, WEBP) e limitar o tamanho máximo de envio (ex: 2MB) via PHP, renomeando o arquivo com um hash único antes de salvá-lo no diretório físico do servidor para evitar conflitos e execução de scripts maliciosos. | Alta |
| **RNF09** | Responsividade | O layout de todas as telas deve se adaptar a monitores, tablets e smartphones, sem rolagem horizontal. Em telas pequenas: menu compacto (botão ☰), tabelas exibidas como cartões, filtros recolhidos atrás de um botão, ações rápidas da tela inicial antes do dashboard, campos com 16px (evita o zoom do iPhone) e botões com área de toque de pelo menos 44px. | Média |
| **RNF10** | Feedback do Sistema | O sistema deve fornecer mensagens de aviso claras e objetivas em caso de erro, sucesso ou validação negada (ex: "Produto excluído com sucesso" ou "Acesso negado"). | Média |
| **RNF11** | Design System Global | O sistema deve utilizar uma padronização visual global baseada no "Ubuntu Dynamic Dark", aplicando variáveis CSS de cores tonais para conforto visual. | Alta | 
| **RNF12** | Formato e Segurança do CSV | O arquivo exportado deve usar codificação UTF-8 com BOM e o ponto e vírgula (;) como separador, para abrir corretamente no Excel em português, com os acentos preservados. Textos iniciados por =, +, - ou @ devem receber um apóstrofo na frente, evitando a execução de fórmulas maliciosas na planilha. | Média |
| **RNF13** | Proteção contra CSRF | Todo formulário que altera dados (POST) deve conter um token CSRF por sessão, validado automaticamente no servidor antes de qualquer processamento. Requisições sem token válido são bloqueadas (HTTP 403). | Alta |
| **RNF14** | Autenticação Reforçada | Após o login, o ID de sessão deve ser regenerado. Após 5 tentativas falhas para o mesmo e-mail (ou 20 para o mesmo IP) em 15 minutos, novas tentativas são bloqueadas temporariamente. Erros internos não devem exibir detalhes do banco ao usuário. | Alta |
| **RNF15** | Cálculos no Servidor | Valores financeiros (multa, total a pagar) e identificadores relacionados (produto, membro) devem ser sempre lidos e recalculados no servidor a partir do banco, nunca confiados ao que vem do formulário. | Alta |
| **RNF16** | Fuso Horário | PHP e PostgreSQL devem operar no fuso America/Sao_Paulo, para que datas, prazos, multas e a saudação não "virem o dia" por diferença de fuso (o PHP usa UTC quando nenhum fuso é configurado). | Alta |
---

### 3.3 Regras de Negócio

#### Módulo de Controle de Acervo e Membros 
| ID | Título | Regra / Condição de Execução |
| :--- | :--- | :--- | 
| **RN01** | Restrição de Exclusão de Produtos | Um produto/título não pode ser deletado do banco de dados se possuir cópias atualmente alugadas. O sistema deve bloquear a ação e exibir um aviso. | 
| **RN02** | Restrição de Exclusão de Membros | Um membro (cliente) não pode ser excluído do sistema se possuir empréstimos em andamento ou multas não pagas. | 
| **RN03** | Status Automático do Membro | O status de um membro deve refletir a sua situação atual: se possui um empréstimo não devolvido ou em atraso, a sua conta deve indicar isso, podendo restringir novos aluguéis. | 
| **RN04** | Exclusividade de Privilégios | Apenas contas com o nível de acesso "Gerente (Adm)" podem acessar as rotas (URLs) e botões de exclusão. Se um "Funcionário Comum" tentar acessar, o sistema deve redirecioná-lo e bloquear a ação. | 
| **RN05** | Proteção de Auto-Bloqueio | Um gerente não pode alterar o status do seu próprio perfil (bloquear-se) através da tela de gerenciamento de usuários. | 
| **RN06** | Preservação de Histórico (Soft Delete) | Caso um produto não possa ser apagado fisicamente (devido à RN01), o sistema deve oferecer a alternativa de apenas zerar o estoque e torná-lo indisponível automaticamente. | 
| **RN07** | Inativação Automática | Clientes com empréstimos atrasados devem ser inativados automaticamente pelo sistema ao iniciar as listagens. | 
---
#### Módulo de Operações de Empréstimo e Auditoria
| ID | Título | Regra / Condição de Execução |
| :--- | :--- | :--- | 
| **RN08** | Bloqueio de Título Indisponível | O sistema não pode permitir a abertura de um empréstimo para um título cujo status seja "Indisponível" ou cuja quantidade em estoque seja zero. |
| **RN09** | Congelamento do Valor da Diária | O valor da diária registrado no momento do empréstimo não pode ser alterado retroativamente, mesmo que o gerente atualize o preço do produto no catálogo durante o período do aluguel. | 
| **RN10** | Aplicação de Multa por Atraso | A multa só deve ser aplicada se a *data_devolucao* for estritamente maior que a *data_fim_prevista*. O cálculo final deve ser: (Dias Previstos $\times$ Diária) + (Dias de Atraso $\times$ Diária) + Taxa Fixa de Multa. |
| **RN11** | Autenticação Dupla para Deletes | Para efetivar a exclusão de qualquer registro (membro ou produto), não basta estar logado como Gerente; o sistema deve exigir a digitação da senha novamente na tela de exclusão. | 
| **RN12** | Integridade da Auditoria | Se um usuário for excluído, os seus rastros de auditoria devem permanecer no banco (ON DELETE SET NULL) para garantir rastreabilidade vitalícia. | 
| **RN13** | Rastreio das Exportações | Toda exportação de logs deve ser registrada na própria auditoria, informando o Gerente responsável, a quantidade de registros exportados e os filtros utilizados. Apenas usuários com o perfil "Gerente" podem exportar. | 

#### Módulo de Renovações, Reservas e Multas
| ID | Título | Regra |
| :--- | :--- | :--- |
| **RN14** | Regras de Renovação | Um empréstimo só pode ser renovado se: (1) ainda estiver no prazo (não atrasado); (2) não tiver atingido o máximo de renovações configurado (padrão: 1); (3) o membro estiver ativo e sem outro empréstimo atrasado; (4) não houver ninguém na lista de espera pelo título. Cada renovação soma os dias configurados (padrão: 7) ao prazo. |
| **RN15** | Fila de Reservas | Só se reserva título sem estoque e que esteja emprestado no momento (títulos disponíveis devem ser emprestados direto, e títulos fora de circulação não aparecem para reserva). Cada membro pode ter uma reserva aguardando por título. Havendo reservas, apenas os primeiros da fila (na quantidade de unidades disponíveis) podem retirar o título; ao emprestar, a reserva passa a "Atendida". |
| **RN16** | Taxa de Multa Configurável | A multa por atraso é calculada na devolução como (dias de atraso x diária congelada) + taxa fixa, e a taxa fixa é definida pelo Gerente (padrão: R$ 5,00). Alterações valem apenas para devoluções futuras. |
| **RN17** | Exportações Restritas | A exportação de dados (CSV) é exclusiva do perfil "Gerente", pois contém dados pessoais (CPF, telefone) e financeiros. Cada exportação é registrada na auditoria. |
| **RN18** | Prazo de Retirada da Reserva | A reserva fica "Aguardando" até o empréstimo ser feito. Quando o título está disponível para o membro (posição na fila dentro do estoque), ele deve ser avisado pelo WhatsApp. O prazo de retirada (padrão: 3 dias) começa a contar apenas quando o funcionário confirma que avisou o cliente e termina no fim do último dia. Vencido o prazo, a reserva é cancelada automaticamente (motivo: "Prazo de retirada expirado") e o próximo da fila passa a ser o próximo a ser avisado. |
| **RN19** | Limite Máximo de Dias de Aluguel | O período de um aluguel (de hoje até a data de devolução prevista, mínimo de 1 dia) não pode ser maior que o limite definido pelo Gerente (padrão: 30 dias). A regra é validada no servidor, no momento de registrar o empréstimo, e vale também para cada renovação: os dias de cada renovação não podem ser maiores que o limite. A data de devolução não pode ser anterior a hoje. |
| **RN20** | E-mail Único do Membro | O e-mail do membro deve ter formato válido e ser único no sistema, ignorando maiúsculas e minúsculas (o sistema grava sempre em minúsculas). Cadastros antigos podem ficar sem e-mail até serem editados. |
---

## 4. Estruturação do Banco de Dados 
O sistema utiliza um banco de dados relacional composto por 5 tabelas principais. As relações garantem a integridade referencial exigida pelas Regras de Negócio.

#### ENTIDADE: *`usuarios`* (Funcionários e Gerentes)
*Armazena as credenciais de acesso do sistema.*
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Identificador único do funcionário. | 
| *`nome`* | VARCHAR(100) | NOT NULL | Nome completo do colaborador. |
| *`email`* | VARCHAR(100) | UNIQUE, NOT NULL | E-mail usado para o login. | 
| *`senha_hash`* | VARCHAR(255) | NOT NULL | Senha criptografada (RNF05). |
| *`perfil_acesso`* | VARCHAR(20) | NOT NULL | Define se é 'Gerente' ou 'Comum' (RF01, RN04). |
| *`status_ativo`* | BOOLEAN | DEFAULT TRUE | Define se o funcionário tem permissão de login no sistema. |
---
#### ENTIDADE: *`membros`* (Clientes da Locadora)
*Armazena os dados dos clientes que realizam os empréstimos.*
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Identificador único do membro. |
| *`nome`* | VARCHAR(100) | NOT NULL | Nome completo do cliente. |
| *`cpf`* | VARCHAR(14) | UNIQUE, NOT NULL | Documento de identificação. |
| *`telefone`* | VARCHAR(20) | | Telefone para contato. |
| *`status_ativo`* | BOOLEAN | DEFAULT TRUE | `true` = Ativo, `false` = Inativo/Bloqueado (RN03). |
| *`email`* | VARCHAR(100) | NULL, ÚNICO (sem diferenciar maiúsculas/minúsculas) | E-mail do membro, gravado em minúsculas (RF35, RN20). Cadastros antigos podem ficar sem e-mail. |

---
#### ENTIDADE: *`produtos`* (Acervo)
*Armazena as informações de filmes, jogos, mangás e outros itens.*
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Identificador único do produto. |
| *`titulo`* | VARCHAR(150) | NOT NULL | Nome da obra. |
| *`categoria`* | VARCHAR(50) | NOT NULL | Ex: Filme, Jogo, Mangá. |
| *`imagem_capa`* | VARCHAR(255) | NULL | Caminho (URL relativa) da imagem salva no servidor (ex: uploads/capas/filme1.jpg). |
| *`quantidade`* | INT | NOT NULL, DEFAULT 0 | Quantidade de cópias físicas em estoque (RF05). |
| *`valor_diaria`* | DECIMAL(10,2) | NOT NULL | Valor base cobrado por dia de aluguel (RF15). |
| *`disponivel`* | BOOLEAN | DEFAULT TRUE | `true` = Disponível, `false` = Indisponível (RF07, RN08). |
---
#### ENTIDADE: *`emprestimos`* (Contrato de Aluguéis)
*Entidade que relaciona as entidades `membros`, `produtos` e `usuarios` (quem fez o empréstimo).*
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Número do contrato de aluguel. |
| *`produto_id`* | INT | FOREIGN KEY, RESTRICT | ID do produto. O RESTRICT impede exclusão se houver aluguel (RN01). |
| *`membro_id`* | INT | FOREIGN KEY, RESTRICT | ID do membro. O RESTRICT impede exclusão do membro (RN02). |
| *`usuario_id`* | INT | FOREIGN KEY, RESTRICT | ID do funcionário que registrou a saída. |
| *`data_inicio`* | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | Data e hora exatas da saída (RF14). |
| *`data_fim_prevista`* | DATE | NOT NULL | Data combinada para devolução (RF14). | 
| *`data_devolucao`* | DATE | NULL | Data em que o item foi realmente entregue (RF16). | 
| *`valor_diaria_cobrado`* | DECIMAL(10,2) | NOT NULL | Preço da diária congelado no momento da saída (RN09). | 
| *`multa_aplicada`* | DECIMAL(10,2) | DEFAULT 0.00 | Valor da multa caso haja atraso na entrega (RF17). |
| *`status`* | VARCHAR(20) | DEFAULT 'Pendente' | Situação: 'Pendente', 'Concluído', 'Atrasado'. |
| *`renovacoes`* | INT | NOT NULL, DEFAULT 0 | Quantas vezes o prazo já foi prorrogado (RN14). |
---
#### ENTIDADE: *`logsAuditoria`* (Trilha de Rastreio)
*Entidade responsável por rastrear todas as ações sensíveis realizadas no sistema.*
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Identificador único do log. |
| *`usuario_id`* | INT | FOREIGN KEY, ON DELETE SET NULL | Usuário que executou a ação. Permite NULL caso o usuário seja excluído (RN12). |
| *`acao`* | VARCHAR(100) | NOT NULL | Tipo da ação (Ex: Novo Empréstimo, Exclusão). |
| *`descricao`* | TEXT | NOT NULL | Detalhes da ação, com os nomes dos envolvidos (RF18). |
| *`data_hora`* | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | Momento exato em que a ação ocorreu. |
---

#### ENTIDADE: *`reservas`* (Lista de Espera)
*Entidade que registra os membros aguardando um título indisponível.*
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Identificador da reserva. |
| *`membro_id`* | INT | FOREIGN KEY, ON DELETE CASCADE | Membro que está esperando. |
| *`produto_id`* | INT | FOREIGN KEY, ON DELETE CASCADE | Título reservado. |
| *`usuario_id`* | INT | FOREIGN KEY, ON DELETE SET NULL | Funcionário que registrou a reserva. |
| *`criada_em`* | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Define a ordem da fila (RN15). |
| *`status`* | VARCHAR(20) | CHECK ('Aguardando', 'Atendida', 'Cancelada') | Situação da reserva. Há um índice único que impede duas reservas "Aguardando" do mesmo membro para o mesmo título. |
| *`avisada_em`* | TIMESTAMP | NULL | Momento em que o funcionário confirmou que avisou o cliente pelo WhatsApp (RN18). |
| *`prazo_retirada`* | DATE | NULL | Último dia para o cliente retirar o título; calculado na confirmação do aviso (RN18). |
| *`motivo_cancelamento`* | VARCHAR(100) | NULL | Motivo quando a reserva é cancelada automaticamente (ex.: "Prazo de retirada expirado"). |
---
#### ENTIDADE: *`configuracoes`* (Parâmetros do Sistema)
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`chave`* | VARCHAR(50) | PRIMARY KEY | Nome da configuração (`taxa_fixa_multa`, `max_dias_aluguel`, `max_renovacoes`, `dias_renovacao`, `dias_retirada_reserva`). |
| *`valor`* | VARCHAR(100) | NOT NULL | Valor atual (RN16). |
| *`descricao`* | TEXT | NULL | Explicação do parâmetro. |
---
#### ENTIDADE: *`login_tentativas`* (Controle de Força Bruta)
| Campo | Tipo | Restrições | Descrição |
| :--- | :--- | :--- | :--- |
| *`id`* | SERIAL | PRIMARY KEY | Identificador. |
| *`email`* | VARCHAR(100) | NOT NULL | E-mail informado na tentativa falha (RNF14). |
| *`ip`* | VARCHAR(45) | NOT NULL | IP de origem da tentativa. |
| *`tentado_em`* | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Momento da tentativa. Registros com mais de 1 dia são limpos automaticamente. |
---

## 5. Diagramas 

###  5.1 Diagrama de Entidade-Relacionamento (MER)

O diagrama abaixo ilustra a estrutura das tabelas do banco de dados e os seus relacionamentos.

```mermaid
erDiagram
    %% Tabela de Usuários (Funcionários/Gerentes)
    USUARIOS {
        int id PK "Identificador único"
        varchar nome "Not Null"
        varchar email "Unique, Not Null"
        varchar senha_hash "Not Null"
        varchar perfil_acesso "Gerente ou Comum"
        boolean status_ativo "Default True"
    }

    %% Tabela de Membros (Clientes)
    MEMBROS {
        int id PK "Identificador único"
        varchar nome "Not Null"
        varchar cpf "Unique, Not Null"
        varchar telefone ""
        boolean status_ativo "Default True"
        varchar email "Unico (opcional em cadastros antigos)"
    }

    %% Tabela de Produtos (Acervo)
    PRODUTOS {
        int id PK "Identificador único"
        varchar titulo "Not Null" 
        varchar categoria "Filme, Jogo, etc"
        int quantidade "Default 0"
        decimal valor_diaria "Not Null"
        varchar imagem_capa "Caminho do arquivo"
        boolean disponivel "Default True"
    }

    %% Tabela de Empréstimos (Transações)
    EMPRESTIMOS {
        int id PK "Número do contrato"
        int produto_id FK "Protegido por RESTRICT"
        int membro_id FK "Protegido por RESTRICT"
        int usuario_id FK "Quem registrou"
        timestamp data_inicio "Data/Hora de saída"
        date data_fim_prevista "Data combinada"
        date data_devolucao "Data real de entrega"
        decimal valor_diaria_cobrado "Preço congelado"
        decimal multa_aplicada "Valor de atraso"
        varchar status "Pendente, Concluído, Atrasado"
        int renovacoes "Default 0"
    }

    %% Tabela de Reservas (Lista de Espera)
    RESERVAS {
        int id PK "Identificador único"
        int membro_id FK "ON DELETE CASCADE"
        int produto_id FK "ON DELETE CASCADE"
        int usuario_id FK "Quem registrou"
        timestamp criada_em "Ordem da fila"
        varchar status "Aguardando, Atendida, Cancelada"
        timestamp avisada_em "Aviso confirmado"
        date prazo_retirada "Fim do prazo"
        varchar motivo_cancelamento "Ex: prazo expirado"
    }

    %% Configurações do sistema
    CONFIGURACOES {
        varchar chave PK "taxa_fixa_multa, max_renovacoes, dias_renovacao"
        varchar valor "Not Null"
        text descricao ""
    }

    %% Controle de tentativas de login
    LOGIN_TENTATIVAS {
        int id PK "Identificador único"
        varchar email "Not Null"
        varchar ip "Not Null"
        timestamp tentado_em "Default Current"
    }

    %% Tabela de Logs (Auditoria)
    LOGSAUDITORIA {
        int id PK "Identificador único"
        int usuario_id FK "ON DELETE SET NULL"
        varchar acao "Not Null"
        text descricao "Not Null"
        timestamp data_hora "Default Current"
    }

    %% Relações (Cardinalidade)
    USUARIOS ||--o{ EMPRESTIMOS : "registra"
    MEMBROS ||--o{ EMPRESTIMOS : "realiza"
    PRODUTOS ||--o{ EMPRESTIMOS : "esta_incluso_em"
    USUARIOS ||--o{ LOGSAUDITORIA : "gera_logs"
    MEMBROS ||--o{ RESERVAS : "aguarda"
    PRODUTOS ||--o{ RESERVAS : "e_reservado_em"
    USUARIOS ||--o{ RESERVAS : "registra_reserva"

```
---
### 5.2 Diagrama de Casos de Uso

O diagrama abaixo ilustra as interações entre os usuários do sistema (Funcionário Comum e Gerente) e as principais funcionalidades do Geek Hub. Ele também demonstra a relação de herança de perfis e as dependências de segurança (Includes).

```mermaid
flowchart LR
    %% Atores
    Funcionario["Funcionário Comum"]
    Gerente["Gerente (Adm)"]

    %% Sistema Geek Hub (Fronteira)
    subgraph Geek Hub - Sistema de Locadora
        direction TB
        
        %% Casos de Uso - Acesso
        UC01(["Fazer Login (Autenticação)"])
        
        %% Casos de Uso - Acervo
        UC02(["Cadastrar Produto"])
        UC03(["Consultar Produto/Acervo"])
        UC04(["Alterar Status do Produto"])
        UC05(["Excluir Produto / Baixa Estoque"])
        
        %% Casos de Uso - Membros
        UC06(["Cadastrar Membro"])
        UC07(["Consultar Membro"])
        UC08(["Alterar Status do Membro"])
        UC09(["Excluir Membro"])
        
        %% Casos de Uso - Empréstimos
        UC10(["Registrar Empréstimo"])
        UC11(["Registrar Devolução e Multas"])
        
        %% Casos de Uso - Segurança / Auditoria
        UC12(["Confirmar Senha Adm (Dupla Autenticação)"])
        UC13(["Consultar Relatório de Auditoria"])
        UC14(["Bloquear/Reativar Acesso de Usuário"])
        UC15(["Exportar Logs de Auditoria (CSV)"])

        %% Casos de Uso - Operação Avançada
        UC16(["Consultar Dashboard"])
        UC17(["Cobrar Atraso via WhatsApp"])
        UC18(["Renovar Empréstimo"])
        UC19(["Consultar Histórico de Membro/Produto"])
        UC20(["Reservar Título (Lista de Espera)"])
        UC21(["Exportar Dados em CSV"])
        UC22(["Consultar Receita e Multas"])
        UC23(["Configurar Taxa de Multa e Renovações"])
        UC24(["Avisar Cliente de Reserva e Confirmar Aviso"])
    end

    %% Associações do Funcionário
    Funcionario --- UC01
    Funcionario --- UC02
    Funcionario --- UC03
    Funcionario --- UC04
    Funcionario --- UC06
    Funcionario --- UC07
    Funcionario --- UC08
    Funcionario --- UC10
    Funcionario --- UC11
    Funcionario --- UC16
    Funcionario --- UC17
    Funcionario --- UC18
    Funcionario --- UC19
    Funcionario --- UC20
    Funcionario --- UC24

    %% Associações do Gerente
    Gerente -->|Herda todos os acessos do Funcionário| Funcionario
    Gerente --- UC05
    Gerente --- UC09
    Gerente --- UC13
    Gerente --- UC14
    Gerente --- UC15
    Gerente --- UC21
    Gerente --- UC22
    Gerente --- UC23

    %% Relacionamentos de Inclusão (Regras de Negócio)
    UC05 -. "<<include>>\n(Obrigatório)" .-> UC12
    UC09 -. "<<include>>\n(Obrigatório)" .-> UC12
    UC14 -. "<<include>>\n(Obrigatório)" .-> UC12
    UC15 -. "<<include>>\n(Aplica os filtros)" .-> UC13
```
---
### 5.3 Diagrama de Classes

O diagrama de classes abaixo ilustra a estrutura das entidades do sistema, os seus atributos (variáveis) e os seus métodos principais (funções). Também demonstra as relações de multiplicidade entre as classes (ex: Um Membro pode ter vários Empréstimos).

```mermaid
classDiagram
    %% Relações entre as Classes (Multiplicidade)
    Usuario "1" -- "*" Emprestimo : registra >
    Membro "1" -- "*" Emprestimo : realiza >
    Produto "1" -- "*" Emprestimo : é_alvo_de >
    Usuario "1" -- "*" LogAuditoria : gera >

    %% Classe Usuario
    class Usuario {
        -int id
        -String nome
        -String email
        -String senha_hash
        -String perfil_acesso
        -boolean status_ativo
        +autenticar(email, senha) bool
        +cadastrarUsuario() void
        +exigirSenhaAdm(senha) bool
        +alterarStatusAcesso() void
    }

    %% Classe Membro
    class Membro {
        -int id
        -String nome
        -String cpf
        -String telefone
        -boolean status_ativo
        +cadastrarMembro() void
        +atualizarStatus() void
        +verificarPendencias() bool
        +excluirMembro() void
    }

    %% Classe Produto
    class Produto {
        -int id
        -String titulo
        -String categoria
        -int quantidade
        -float valor_diaria
        -String imagem_capa
        -boolean disponivel
        +cadastrarProduto() void
        +atualizarEstoque(quantidade) void
        +alterarStatus() void
        +excluirProduto() void
    }

    %% Classe Emprestimo 
    class Emprestimo {
        -int id
        -int produto_id
        -int membro_id
        -int usuario_id
        -DateTime data_inicio
        -Date data_fim_prevista
        -Date data_devolucao
        -float valor_diaria_cobrado
        -float multa_aplicada
        -String status
        +registrarSaida() void
        +registrarDevolucao() void
        +calcularMulta(diasAtraso) float
        +calcularTotal() float
    }

    %% Classe LogAuditoria
    class LogAuditoria {
        -int id
        -int usuario_id
        -String acao
        -String descricao
        -DateTime data_hora
        +registrarLog(usuario, acao, descricao) void
        +exportarCSV(filtros) void
    }

```
---
### 5.4 Diagrama de Fluxo 

O fluxograma abaixo detalha o processo de **Empréstimo e Devolução** de um item, que é o núcleo da locadora. Ele demonstra as validações de regras de negócio (RN) que o sistema realiza de forma invisível no back-end (PHP) para garantir a integridade da operação.

```mermaid
flowchart TD

    %% Início do Empréstimo
    A([Início: Solicitação de Empréstimo]):::startEnd --> B{Produto Disponível?<br>Estoque > 0?}:::decision
    
    %% Validações de Saída
    B -- Não --> C[Bloquear Ação: Exibir Erro RN08]:::error --> Z([Fim da Operação]):::startEnd
    B -- Sim --> D{Membro possui<br>Pendências?}:::decision
    
    D -- Sim --> E[Bloquear Ação: Exibir Erro RN03]:::error --> Z
    D -- Não --> F[Registrar Empréstimo no DB]:::process
    
    %% Efetivação do Empréstimo
    F --> G[Congelar Valor da Diária RN09]:::process
    G --> H[Atualizar Produto para Indisponível]:::process
    H --> TR[Gerar Log de Auditoria na Saída]:::process
    TR --> I([Fim: Produto Entregue ao Cliente]):::startEnd

    %% Linha do tempo imaginária para devolução
    I -. "Dias depois..." .-> J([Início: Processo de Devolução]):::startEnd
    
    %% Processo de Devolução
    J --> K{Entregue com<br>Atraso?}:::decision
    
    K -- Sim --> L[Calcular Multa + Diárias Extras RN10]:::process
    K -- Não --> M[Calcular apenas Valor Padrão]:::process
    
    L --> N[Processar Pagamento e Finalizar Contrato]:::process
    M --> N
    
    N --> O[Atualizar Produto para Disponível]:::process
    O --> TR2[Gerar Log de Auditoria da Devolução]:::process
    TR2 --> P([Fim: Devolução Concluída]):::startEnd

```
---
