# Changelog

Todas as mudanças relevantes do Geek Hub são registradas aqui.
Formato inspirado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/).

## [1.6.0] - 2026-12-16

### Adicionado
- **E-mail do membro:** novo campo no cadastro e na edição de membros, com validação de formato (nome@dominio.com) e verificação de unicidade (sem diferenciar maiúsculas de minúsculas; o e-mail é gravado em minúsculas). É obrigatório no cadastro; membros antigos, sem e-mail, podem continuar em branco na edição até serem completados. O e-mail aparece na listagem, no perfil do membro e na exportação CSV, e pode ser usado na busca de membros.
- **Limite de dias de aluguel (definido pelo Gerente):** novo parâmetro em Configurações (de 1 a 365 dias; padrão: 30). O servidor recusa novos empréstimos cujo período ultrapasse o limite e informa a data máxima de devolução permitida; o campo de data do formulário também passa a mostrar o limite. A regra vale para cada renovação (os dias de cada renovação não podem ser maiores que o limite) e a data de devolução não pode mais ser anterior a hoje.
- **README:** nova seção "Estrutura de Pastas e Arquivos", com descrição resumida, árvore de diretórios comentada e resumos de instalação e execução. Novos requisitos RF35 e RF36 e regras RN19 e RN20.

### Alterado
- **Banco de dados:** `membros` ganhou a coluna `email` (com índice único) e `configuracoes` ganhou `max_dias_aluguel`. Recrie o banco com o `db/dump_geekhub.sql` atualizado.
- **Cadastro e edição de membros:** os formulários mantêm o que foi digitado quando há erro, e as mensagens de erro de banco deixaram de ser exibidas na tela (ficam no log do servidor).
- **Configurações:** os dias por renovação não podem ser maiores que o limite de dias de aluguel.

## [1.5.0] - 2026-12-11

### Adicionado
- **Filtros na tela de Atrasos:** busca por **nome ou CPF** do membro (o CPF pode ser digitado com ou sem pontos e traço) e por **período do prazo de devolução** ("de" e "até", com correção automática se as datas vierem invertidas). Os totais do topo (quantidade de atrasados e multas acumuladas) passam a considerar apenas o resultado filtrado, os filtros são mantidos ao trocar de página e, no celular, ficam recolhidos atrás do botão "Filtros".
- O **CPF** do membro agora aparece na tabela de atrasos, para conferir o resultado da busca.

### Alterado
- **Dashboard da tela inicial:** todo o conteúdo (título, indicadores e gráficos) fica dentro de uma caixa levemente translúcida, com o título "Visão Geral" em azul claro e uma linha divisória, melhorando a leitura sobre o papel de parede.
- **Banco de dados:** nenhuma alteração nesta versão.

## [1.4.0] - 2026-12-08

### Adicionado
- **Prazo de retirada das reservas:** quando o título reservado fica disponível, o próximo da fila aparece como "Avisar agora". A tela "Avisar cliente" abre o WhatsApp com a mensagem pronta e pergunta se o funcionário **já avisou o cliente**; só depois do "Sim, já avisei" o prazo (padrão: 3 dias, ajustável em Configurações) começa a contar.
- **Cancelamento automático:** vencido o prazo sem o empréstimo, a reserva é cancelada (motivo "Prazo de retirada expirado"), registrada na auditoria como ação do "Sistema" e o próximo da fila passa a ser sinalizado para aviso. Não precisa de agendador: a rotina roda a cada página aberta.
- **Dashboard:** novo indicador "Reservas a avisar (WhatsApp)".
- Reservas aguardando mostram o prazo restante e podem ser lembradas pelo WhatsApp.

### Alterado
- **Histórico do membro e do produto:** as reservas deixaram de ser uma lista simples e passaram a usar a mesma tabela do restante do sistema (cabeçalhos, situação, prazo de retirada).
- **Banco de dados:** `reservas` ganhou `avisada_em`, `prazo_retirada` e `motivo_cancelamento`, e `configuracoes` ganhou `dias_retirada_reserva`. Recrie o banco com o `db/dump_geekhub.sql` atualizado.
- **Configurações:** novo campo "Prazo para retirar um título reservado (dias)", de 1 a 30.
- **Auditoria:** as ações automáticas (reserva expirada) aparecem com o funcionário "Sistema (automático)".
- **Documentação:** README atualizado (RF33, RF34, RN18, tabela `reservas`, diagrama ER e casos de uso).

### Corrigido
- **Componentes quebrados:** as etiquetas de status (ex.: "Aguardando devolução", "Disponível para retirada") quebravam em duas linhas e perdiam a borda arredondada. Agora mantêm o formato de pílula em qualquer largura.

## [1.3.0] - 2026-12-07

### Adicionado
- **Foto de perfil:** upload em "Meu Perfil" (JPG, PNG ou WEBP, até 2 MB, validado pelo conteúdo do arquivo e recortado em quadrado quando a extensão GD existe). Sem foto, o avatar mostra as iniciais do nome e sobrenome. As fotos ficam em `uploads/perfis/` (ignorada pelo Git) e **não exigem mudança no banco de dados**.
- **Menu compacto no celular** (botão ☰) e **filtros recolhidos** atrás de um botão nas listagens.
- **Avatar** no menu superior, no painel da tela inicial e na lista de usuários (foto ou iniciais).
- **Saudação** na tela inicial atualizada pelo relógio do aparelho do usuário.

### Segurança
- **Meu Perfil:** erros de banco deixaram de aparecer na tela (ficam no log do servidor).
- `uploads/perfis/` entrou no `.gitignore`: as fotos são dados pessoais e não devem ir para o GitHub.

### Corrigido
- **Fuso horário:** o PHP usava UTC, então a data virava "amanhã" e a saudação ficava errada a partir das 21h; isso também podia gerar multa de 1 dia a mais em devoluções feitas à noite. Agora PHP e PostgreSQL usam America/Sao_Paulo.
- **Saudação:** "Bom dia" / "Boa tarde" / "Boa noite" seguem o horário local do usuário (madrugada = boa noite).

### Alterado
- **Auditoria:** os valores variáveis das descrições (nomes entre aspas, valores em R$, datas, CPFs, quantidades) aparecem no mesmo azul do nome do funcionário.
- **Visual:** botões de ação (Histórico, Editar, Excluir...) com tamanho único em 2 colunas; botões dos filtros com mesma altura e mesma ordem em todas as telas; barras de botões (Voltar, Cadastrar) sempre alinhadas à esquerda; gráficos do dashboard em azul no lugar do verde; indicadores do dashboard sem "buraco" na última linha.
- **Mobile:** ações rápidas antes do dashboard, atalhos compactos, áreas de toque maiores e paginação mais fácil de tocar.
- **Banco de dados:** nenhuma alteração nesta versão (as fotos ficam em arquivos).

## [1.2.0] - 2026-12-06

### Adicionado
- **Dashboard** na tela inicial: empréstimos em andamento, vencendo hoje, atrasados, reservas aguardando, receita do mês (Gerente) e gráficos dos itens mais alugados e da receita dos últimos 6 meses.
- **Alerta de atrasos** no menu (contador) e tela `emprestimos/atrasos.php` com a multa atual e botão **Cobrar no WhatsApp** (link `wa.me` com a mensagem pronta).
- **Exportação CSV** de empréstimos, membros e acervo (Gerente), respeitando os filtros da tela.
- **Relatório de Receita e Multas** por período, com exportação em CSV (Gerente).
- **Renovação de empréstimo** com regras (no prazo, limite de renovações, membro sem atrasos, sem fila de espera).
- **Perfil do membro** e **perfil do produto** com histórico de empréstimos.
- **Reservas / lista de espera** para títulos indisponíveis, com aviso por WhatsApp e conversão em empréstimo.
- **Configurações do sistema** (Gerente): taxa fixa de multa, máximo de renovações e dias por renovação.
- **Paginação** em todas as listagens, mantendo os filtros.
- **Cancelamento de reserva com confirmação por senha**, na mesma tela de confirmação usada para excluir produtos.
- Toda **exportação de dados** (empréstimos, membros, acervo e receita) é registrada na auditoria, com a quantidade de registros e os filtros usados.
- `docs/screenshots/LEIAME.md` com a lista das capturas de tela do README.
- `db/dump_geekhub.sql` atualizado com as novas tabelas (`reservas`, `configuracoes`, `login_tentativas`) e a coluna `renovacoes` em `emprestimos`.

### Segurança
- **Devolução:** a multa, o produto e o membro agora são lidos e recalculados no servidor; o formulário envia apenas o id do empréstimo. Antes, o valor da multa vinha de um campo editável.
- **CSRF:** todos os formulários POST possuem token, validado de forma global.
- **Login:** regeneração do ID de sessão, bloqueio temporário após tentativas falhas e mensagens de erro genéricas (sem detalhes do banco).
- Consultas SQL com dados do formulário passaram a usar parâmetros (prepared statements) no novo empréstimo e na devolução.
- **Novo empréstimo:** o servidor passou a validar se o membro está ativo, se a data é válida e se a fila de reservas permite a retirada do título.
- Mensagens de erro de banco deixaram de ser exibidas na tela (ficam no log do servidor).

### Alterado
- **Reservas:** a tela de nova reserva lista apenas os títulos que podem ser reservados (sem estoque e emprestados no momento), e o cancelamento exige a confirmação da senha.
- **Empréstimos, atrasos e reservas:** mais espaço entre os botões de ação (Devolver, Renovar, Cobrar...), evitando cliques acidentais.
- **Tela inicial:** nova organização em duas colunas — usuário e dashboard à esquerda, ações rápidas à direita.
- A taxa fixa de multa deixou de ser fixa no código e passou a ser configurável.
- README atualizado (novos requisitos, regras de negócio, banco de dados e diagramas).

### Corrigido
- **Botão Renovar:** o token de segurança caía dentro de um atributo HTML, deixando texto solto na tela e bloqueando a renovação ("Requisição bloqueada"). A janelinha de confirmação do navegador também foi removida.
- **Telas de exclusão:** o botão "Confirmar Ação" voltou ao tamanho original (uma regra de CSS nova o estava reduzindo).
- **Perfil do produto:** o caminho da capa passou a seguir o mesmo padrão das telas de exclusão.

## [1.1.0] - 2026-11-14

### Adicionado
- **Layout responsivo** para celulares e tablets: menu compacto, tabelas em formato de cartões, campos e botões com área de toque adequada.
- **Exportação de logs de auditoria em CSV** (todos ou filtrados), exclusiva para Gerentes, com registro da exportação na própria auditoria.

### Corrigido
- Acentos corrompidos no banco de dados (`Pok├®mon` → `Pokémon`) e script de correção.
- Dezenas de erros de digitação no README e inconsistências entre as tabelas e o banco.