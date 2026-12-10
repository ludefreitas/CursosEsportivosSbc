# Plano de exclusão de contas e retomada de vínculos

Registrado em 08/12/2026. Status: proposta para implementação futura, solicitada pelo usuário. Este documento não executa exclusões, migrações nem alterações na aplicação.

## Objetivo

Permitir que o próprio usuário exclua sua conta, eliminando os dados pessoais definidos no levantamento, preservando a integridade do histórico e permitindo reconhecimento no recadastro e consulta restrita do CPF para auditoria.

O modelo é de retenção protegida e pseudonimização, não de anonimização definitiva: CPF recuperável e histórico podem ser associados novamente à pessoa. Informar isso na confirmação, com finalidade e prazo de retenção a definir antes da implementação.

## Fluxo de exclusão

1. Exigir confirmação de identidade do usuário.
2. Apresentar o impacto real: pessoas e dependentes afetados, inscrições e agendamentos futuros, vagas liberadas e dados retidos ou eliminados.
3. Solicitar confirmação explícita na interface.
4. Cancelar inscrições matriculadas, aguardando matrícula e em lista de espera; cancelar agendamentos futuros. Criar status específicos, seguindo o padrão de cada tabela, com rótulo em português “Cancelado por exclusão da conta” ou “Cancelada por exclusão da conta”.
5. Registrar status anterior, data, motivo e identificador da operação para cada vínculo encerrado.
6. Liberar somente vagas efetivamente ocupadas, respeitando as regras existentes de capacidade e fila.
7. Encerrar o acesso e invalidar sessões, credenciais utilizáveis, recuperação de senha e tokens.
8. Eliminar dados pessoais e anexos conforme inventário; preservar identificadores internos necessários à integridade referencial.

Não apagar fisicamente inscrições e agendamentos. Preservar o status histórico dos registros passados, como presença, falta e cancelamentos anteriores. Definir precisamente os estados elegíveis e limites de data antes de implementar.

## CPF e auditoria

- Remover o CPF legível do cadastro operacional quando a exclusão for concluída.
- Preservar uma impressão HMAC-SHA-256 do CPF normalizado, usando chave secreta exclusiva, para localizar o registro no retorno. Não usar hash simples de CPF.
- Guardar o CPF com criptografia autenticada em armazenamento restrito de auditoria, usando chave diferente da usada no HMAC.
- Proteger chaves fora do banco e do repositório, com controle de acesso, versões, backup protegido, recuperação e estratégia de rotação. Não gerar ou registrar segredos neste documento.
- Disponibilizar ao admin-master consulta pontual “Consultar CPF para auditoria”, com nova autenticação, justificativa e trilha de acesso. Não registrar o CPF legível nos logs nem incluí-lo automaticamente em listas, PDFs ou exportações.
- Definir finalidade, autorização e prazo de retenção antes da entrega.

## Dependentes e funções especiais

Cada pessoa, inclusive dependentes com CPF, terá identificação própria pelo HMAC. Reconhecer um CPF não comprova identidade nem responsabilidade legal.

Não eliminar automaticamente dados de dependentes que tenham outro responsável ativo, conta própria ou vínculos independentes. Apresentar o tratamento individual na confirmação; quando necessário, resolver a transferência de responsabilidade antes de concluir. No retorno, validar novamente o vínculo com o responsável. Definir tratamento de pessoas sem CPF caso existam.

Contas com funções de professor, gestor ou outras atribuições exigem tratamento específico para evitar turmas, locais ou processos sem responsável.

## Recadastro e restauração

1. Calcular o HMAC do CPF informado e localizar eventual registro preservado, sem expor sua existência publicamente.
2. Verificar a identidade antes de associar o novo cadastro ao histórico; apenas informar CPF não basta.
3. Repreencher os dados pessoais necessários no registro recuperado, preservando seu identificador interno.
4. Apresentar vínculos anteriores elegíveis e permitir confirmação do usuário para retomada.
5. Revalidar prazo, situação da turma/horário, critérios de participação, duplicidade e disponibilidade no momento da restauração.
6. Registrar nova movimentação, sem apagar o encerramento anterior.

O status anterior será preservado como referência, mas sua restauração não é garantida nem automática. A exclusão libera vagas. Nunca exceder capacidade ou retirar vaga de outro participante. Registros não elegíveis permanecem cancelados, com motivo informado.

Para lista de espera, a recomendação pendente de definição é retornar ao fim da fila atual, preservando a posição anterior apenas no histórico.

## Listas, consultas e relatórios

- Mostrar “Cadastro excluído” no lugar da identificação pessoal.
- Exibir o status específico de encerramento e, quando pertinente, o status anterior no histórico.
- Retirar os vínculos cancelados das listas operacionais de chamada, ocupação e fila ativa.
- Preservar contagens históricas e movimentações com regras explícitas, sem confundir cancelados com ativos.
- Adaptar consultas e telas que hoje exigem nome, contato, CPF ou cadastro completo.
- Aplicar as mesmas regras em relatórios, exportações, gráficos e PDFs. Qualquer novo gerador de PDF deve seguir PDFS_CONFIGURACAO.md.

## Arquitetura e integridade

- Criar serviço central de encerramento com tratamento explícito para cada módulo vinculado a pessoas/contas.
- Usar transação para as alterações consistentes de banco, com controle de concorrência em cancelamento, liberação de vagas e restauração.
- Tornar o processo idempotente: repetir ou retomar uma operação não pode duplicar cancelamentos, notificações ou liberação de vagas.
- Controlar a remoção de anexos por etapas persistidas e tentativas recuperáveis: operações de arquivos não são revertidas por rollback SQL.
- Definir estados de processamento para não anunciar exclusão concluída enquanto houver etapas obrigatórias pendentes.
- Manter chaves estrangeiras e identificadores internos, sem substituí-los por um CPF fictício ou por um único registro coletivo.
- Executar migrações explícitas e separadas. Não executar alterações ou inspeções estruturais do banco no fluxo HTTP.

No esquema observado, contas.cpf referencia pessoas.cpf, e pessoas.cpf é obrigatório e único. Essa dependência precisa de migração planejada antes de remover o CPF legível. Inscrições e agendamentos usam pessoa_id, o que favorece manter o registro interno. Confirmar o esquema real e todos os vínculos antes de implementar.

## Inventário obrigatório antes de implementar

Mapear dados pessoais e referências em pessoas, contas, dependentes, inscrições, agendamentos, eventos especiais, presenças, atestados, documentos, notificações, tokens, logs, integrações, exportações, snapshots e arquivos. Verificar também vínculos por CPF, consultas com INNER JOIN e campos obrigatórios.

Definir o tratamento de backups e restaurações para evitar reintroduzir dados eliminados, observando a política de retenção. Mapear efeitos externos e notificações para não enviar dados pessoais após o encerramento.

## Critérios de validação e implantação

- Testar exclusão com e sem vínculos; todos os estados de inscrição e agendamento; dependentes compartilhados e contas com funções especiais.
- Testar sessões abertas, recuperação de senha, tokens e acesso após encerramento.
- Testar repetição da solicitação, falha intermediária, retomada e remoção de anexos.
- Testar concorrência na última vaga, contagens, fila de espera e restauração com e sem disponibilidade.
- Testar recadastro com o mesmo CPF, verificação de identidade e permissões de responsáveis.
- Validar listas, chamadas, consultas históricas, gráficos, relatórios, PDFs e exportações sem identificação pessoal residual indevida.
- Validar integridade referencial, ausência de vínculos órfãos e preservação dos históricos.
- Validar controle de acesso à auditoria, sigilo de logs e recuperação segura das chaves.
- Executar primeiro em ambiente de testes com dados fictícios; implantar gradualmente com backup e plano de recuperação.

Não prometer ausência absoluta de erros. A liberação depende do inventário, das migrações revisadas e da evidência dos testes.

## Novos módulos

Antes de implementar qualquer recurso semelhante a inscrições ou agendamentos, definir sua participação no encerramento de conta: cancelamento, vagas, histórico, dados pessoais, dependentes e eventual retomada. Integrar o recurso ao serviço central e aos critérios de validação.

## Próxima etapa

Quando o usuário solicitar a implementação, começar pelo inventário e apresentar o plano concreto de migração e as decisões pendentes. Este documento não autoriza execução futura automática, commit ou push.
