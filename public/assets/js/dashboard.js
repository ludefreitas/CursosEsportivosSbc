(function (window, $) {
    const App = window.App || {};

    App.dashboard = Object.assign(App.dashboard || {}, {
        init: function () {
            let correctionTrigger = null;

            function closeIdentityCorrection($modal) {
                $modal.addClass('hidden').attr('aria-hidden', 'true');
                if (correctionTrigger) {
                    const $editor = $(correctionTrigger).closest('#dashboard-dependent-modal');
                    $editor.prop('inert', false);
                    correctionTrigger.focus({ preventScroll: true });
                    correctionTrigger = null;
                }
            }

            $(document).on('click', '[data-open-identity-correction]', function (event) {
                const $trigger = $(this);
                const $modal = $('#identity-correction-modal');
                const form = $modal.find('form')[0];
                if (!form) return;
                event.preventDefault();

                const name = $trigger.attr('data-person-name');
                const field = $trigger.attr('data-open-identity-correction');
                const isCpf = field === 'cpf';
                const label = isCpf ? 'CPF' : 'data de nascimento';
                const personId = $trigger.attr('data-person-id');
                const $previous = $('[data-correction-history-person]').filter(function () {
                    return this.dataset.correctionHistoryPerson === personId && this.dataset.correctionHistoryField === field;
                }).first();
                form.reset();
                $modal.find('[data-identity-correction-error]').addClass('hidden').empty();
                form.elements.pessoa_id.value = personId;
                form.elements.campo.value = field;
                const input = form.elements.valor;
                input.type = isCpf ? 'text' : 'date';
                input.inputMode = isCpf ? 'numeric' : '';
                input.placeholder = isCpf ? '000.000.000-00' : '';
                if (isCpf) {
                    input.maxLength = 14;
                    input.setAttribute('data-identity-correction-cpf', '1');
                } else {
                    input.removeAttribute('maxlength');
                    input.removeAttribute('data-identity-correction-cpf');
                }
                $modal.find('#identity-correction-title').text('Corrigir ' + label + ' de ' + name);
                $modal.find('[data-identity-correction-field]').text(isCpf ? 'CPF correto' : 'Data de nascimento correta');
                $modal.find('[data-identity-correction-document]').text('Foto do documento oficial de ' + name);
                $modal.find('[data-identity-correction-history]').toggleClass('hidden', !$previous.length).text(
                    $previous.length ? 'Último pedido para este dado em ' + $previous.attr('data-correction-history-date') +
                    '. Andamento: ' + $previous.attr('data-correction-history-status') + '.' : ''
                );
                correctionTrigger = this;
                $trigger.closest('#dashboard-dependent-modal').prop('inert', true);
                $modal.removeClass('hidden').attr('aria-hidden', 'false');
                input.focus();
            });
            $(document).on('click', '[data-close-identity-correction]', function () {
                const $modal = $('#identity-correction-modal');
                if ($modal.find('[type="submit"]').prop('disabled')) return;
                closeIdentityCorrection($modal);
            });
            $(document).on('submit', '#identity-correction-modal form', async function (event) {
                event.preventDefault();
                const form = this;
                const $form = $(form);
                const $button = $form.find('[type="submit"]');
                const $error = $form.find('[data-identity-correction-error]');
                if ($button.prop('disabled')) return;
                $error.addClass('hidden').empty();
                if (form.elements.campo?.value === 'cpf' && !App.core.cpfValido(form.elements.valor.value)) {
                    App.core.validarCampoInline(form.elements.valor, true);
                    form.elements.valor.focus();
                    return;
                }
                $button.prop('disabled', true);
                const uploadError = await App.core.verificarArquivosEnvio($form.find('[name="documento"]')[0]?.files, 'Selecione a imagem do documento oficial. O arquivo é obrigatório para solicitar correção de CPF ou data de nascimento.');
                if (uploadError) { $error.text(uploadError).removeClass('hidden'); $button.prop('disabled', false); return; }
                $.ajax({
                    url: form.action,
                    method: 'POST',
                    data: new FormData(form),
                    processData: false,
                    contentType: false,
                    dataType: 'json'
                }).done(function (response) {
                    if (!response || response.success === false || typeof response.status_html !== 'string') {
                        $error.text(App.core.extrairMensagemErroUpload({ status: 200, responseJSON: response || {} }).mensagem).removeClass('hidden'); return;
                    }
                    $('#identity-correction-status-region').html(response.status_html);
                    form.reset();
                    closeIdentityCorrection($('#identity-correction-modal'));
                    App.core.abrirPopup('sucesso', response.message);
                }).fail(function (xhr) {
                    $error.text(App.core.extrairMensagemErroUpload(xhr).mensagem).removeClass('hidden');
                }).always(function () {
                    $button.prop('disabled', false);
                });
            });
            let pendingEnrollmentCancellationForm = null;
            let susEditorSequence=0;
            let bookingFilterRequest = null;
            $(document).on('click', '#meus-agendamentos [data-booking-filter] a', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();

                const filter = this.closest('[data-booking-filter]').dataset.bookingFilter;
                const pageUrl = new URL(this.href);
                const currentSeason = new URLSearchParams(window.location.search).get('temporada_inscricoes');
                if (currentSeason) pageUrl.searchParams.set('temporada_inscricoes', currentSeason);
                const requestUrl = new URL(pageUrl);
                requestUrl.hash = '';
                requestUrl.searchParams.set('painel', 'agendamentos');

                if (bookingFilterRequest) bookingFilterRequest.abort();
                const $panel = $('#meus-agendamentos').attr('aria-busy', 'true');
                const request = $.getJSON(requestUrl.href);
                bookingFilterRequest = request;
                request.done(function (response) {
                    if (!response || !response.success || !response.html) {
                        App.core.abrirPopup('erro', 'Não foi possível consultar os agendamentos.');
                        return;
                    }
                    const restoreFocus = $panel[0].contains(document.activeElement);
                    $panel.replaceWith(response.html);
                    window.history.replaceState(window.history.state, '', pageUrl.href);

                    $('#minhas-inscricoes-cursos .dashboard-history-filters a').each(function () {
                        const seasonUrl = new URL(this.href);
                        ['ano_agendamentos', 'mes_agendamentos'].forEach(function (name) {
                            if (pageUrl.searchParams.has(name)) {
                                seasonUrl.searchParams.set(name, pageUrl.searchParams.get(name));
                            } else {
                                seasonUrl.searchParams.delete(name);
                            }
                        });
                        this.href = seasonUrl.href;
                    });

                    if (restoreFocus) {
                        const selected = document.querySelector('#meus-agendamentos [data-booking-filter="' + filter + '"] [aria-current="page"]');
                        if (selected) selected.focus({ preventScroll: true });
                    }
                }).fail(function (xhr, status) {
                    if (status !== 'abort') App.core.abrirPopup('erro', App.core.extrairMensagemErroAjax(xhr).mensagem);
                }).always(function () {
                    $panel.removeAttr('aria-busy');
                    if (bookingFilterRequest === request) bookingFilterRequest = null;
                });
            });

            $(document).on('click', '[data-booking-justification]', function () {
                App.core.abrirPopup('info', String($(this).attr('data-booking-justification') || 'Nenhum motivo informado.'));
            });
            $(document).on('submit', '[data-dashboard-cancel-booking]', function (event) {
                event.preventDefault();
                if (!window.confirm('Deseja excluir este agendamento e liberar a vaga?')) return;
                const $form = $(this), $button = $form.find('button');
                if ($button.prop('disabled')) return;
                $button.prop('disabled', true);
                $.ajax({ url: $form.attr('action'), method: 'POST', data: $form.serialize(), dataType: 'json' })
                    .done(function (response) {
                        if (!response || response.success === false) {
                            App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível excluir o agendamento.'));
                            return;
                        }
                        window.location.reload();
                    }).fail(function (xhr) {
                        App.core.abrirPopup('erro', App.core.extrairMensagemErroAjax(xhr).mensagem);
                    }).always(function () { $button.prop('disabled', false); });
            });
            const highlightEnrollmentId = new URLSearchParams(window.location.search).get('inscricao_destaque');
            if (highlightEnrollmentId) {
                const $highlightedEnrollment = $('[data-dashboard-enrollment-id="' + String(highlightEnrollmentId).replace(/[^0-9]/g, '') + '"]').first();
                if ($highlightedEnrollment.length) {
                    $highlightedEnrollment.addClass('dashboard-enrollment-highlight');
                    window.setTimeout(function () {
                        $highlightedEnrollment[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }, 150);
                    window.setTimeout(function () {
                        $highlightedEnrollment.removeClass('dashboard-enrollment-highlight');
                    }, 6000);
                }
                if (window.history && window.history.replaceState) {
                    const cleanUrl = new URL(window.location.href);
                    cleanUrl.searchParams.delete('inscricao_destaque');
                    if ($highlightedEnrollment.length) {
                        cleanUrl.searchParams.set('temporada_inscricoes', $('#dashboard-course-enrollments-panel').attr('data-selected-enrollment-season'));
                    }
                    window.history.replaceState({}, document.title, cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
                }
            }

            function enrollmentActionUrl(form) {
                const url = new URL(form.action);
                const filters = new URLSearchParams(window.location.search);
                ['temporada_inscricoes', 'ano_agendamentos', 'mes_agendamentos'].forEach(function (name) {
                    if (filters.has(name)) url.searchParams.set(name, filters.get(name));
                });
                return url.href;
            }

            function getModal() {
                return $('#dashboard-certificates-modal');
            }

            function getContent() {
                return $('#dashboard-certificates-modal-content');
            }

            function getDependentModal() {
                return $('#dashboard-dependent-modal');
            }

            function getDependentContent() {
                return $('#dashboard-dependent-modal-content');
            }

            function getDependentCreateModal() {
                return $('#dashboard-dependent-create-modal');
            }

            function getDependentCreateContent() {
                return $('#dashboard-dependent-create-modal-content');
            }

            function getHealthCertificatesModal() {
                return $('#dashboard-health-certificates-modal');
            }

            function getHealthCertificatesContent() {
                return $('#dashboard-health-certificates-modal-content');
            }

            function addDependentFieldHelp($scope) {
                const messages = {
                    full_name: 'Nome completo da pessoa, sem abreviações.', cpf: 'CPF da pessoa. Este número identifica o cadastro e não pode ser duplicado.',
                    birth_date: 'Data de nascimento usada para calcular a idade e verificar a elegibilidade.', sexo: 'Sexo usado nas regras de turmas específicas por gênero.',
                    phone_whatsapp: 'WhatsApp com DDD do responsável. Para dependentes, altere o número no cadastro do responsável.', email: 'E-mail para contato e comunicações sobre o cadastro.',
                    numero_cartao_sus: 'Informe os 15 dígitos do Cartão Nacional de Saúde (CNS). Esse dado é importante para manter seu cadastro atualizado. Se não souber o número ou tiver dúvidas, procure uma Unidade Básica de Saúde (UBS) para obter ou confirmar a informação e atualize este campo.', eh_pcd: 'Indica Pessoa com Deficiência e exige a documentação correspondente.',
                    eh_pvs: 'Indica Pessoa em Situação de Vulnerabilidade Social e exige documentação.', eh_plm: 'Indica Pessoa com Limitação de Mobilidade e exige documentação.',
                    zip_code: 'CEP do endereço da pessoa.', street: 'Nome da rua, avenida ou logradouro.', address_number: 'Número do imóvel.', address_complement: 'Complemento do endereço, como bloco ou apartamento.',
                    neighborhood: 'Bairro do endereço.', city: 'Cidade do endereço.', state: 'Sigla do estado com duas letras.',
                    responsavel1_nome: 'Nome do primeiro responsável legal ou familiar.', responsavel1_cpf: 'CPF do primeiro responsável informado.',
                    responsavel2_nome: 'Nome de um segundo responsável, quando houver.', responsavel2_cpf: 'CPF do segundo responsável, quando houver.',
                    emergency_contact_name: 'Pessoa que deve ser procurada em uma emergência.', emergency_contact_phone: 'Telefone de emergência, obrigatoriamente diferente do WhatsApp do responsável autenticado.'
                };
                $scope.find('input[name], select[name], textarea[name], [data-help-field]').each(function () {
                    const $field = $(this);
                    const name = String($field.attr('name') || $field.attr('data-help-field') || '');
                    if (!messages[name] || $field.attr('type') === 'hidden') return;
                    const $label = $field.closest('label');
                    const $title = $label.children('span').first();
                    if (!$title.length || $title.find('[data-dependent-field-help]').length) return;
                    $title.append(' ').append($('<button>', {
                        type: 'button', class: 'field-help-button', text: '?',
                        'aria-label': 'Ajuda sobre ' + $title.clone().children().remove().end().text().trim(),
                        'data-dependent-field-help': '1', 'data-field-help-message': messages[name]
                    }));
                });
            }

            function closeCourseEnrollmentDetailsModal() {
                $('#dashboard-course-enrollment-details-modal').addClass('hidden').attr('aria-hidden', 'true');
                $('#dashboard-course-enrollment-details-body').empty();
            }

            function enrollmentDetailLine(label, value) {
                return $('<p>').append($('<strong>', { text: label + ': ' })).append(document.createTextNode(String(value || '-')));
            }

            $(document).on('click', '.dashboard-course-enrollment-details-open', function () {
                let details = {};
                try {
                    details = JSON.parse(String($(this).attr('data-details') || '{}'));
                } catch (error) {
                    App.core.abrirPopup('erro', 'Não foi possível carregar os detalhes desta inscrição.');
                    return;
                }

                const $body = $('#dashboard-course-enrollment-details-body').empty();
                const $details = $('<div>', { class: 'course-enrollment-details' });
                $details.append($('<h4>', { text: 'Inscrição Nº ' + String(details.id || '') }));
                $details.append(enrollmentDetailLine('Pessoa', details.pessoa));
                $details.append(enrollmentDetailLine('Data de nascimento', details.nascimento));
                $details.append(enrollmentDetailLine('Turma', details.turma));
                const classInformation = String(details.informacao_turma || '').trim();
                if (classInformation) {
                    $details.append($('<section>', { class: 'course-class-information-highlight' })
                        .append($('<strong>', { text: 'Informação da turma' }), $('<p>', { text: classInformation }).css('white-space', 'pre-line')));
                }
                $details.append(enrollmentDetailLine('Modalidade', details.modalidade));
                $details.append(enrollmentDetailLine('Temporada', details.temporada));
                $details.append(enrollmentDetailLine('Status atual', details.status));
                $details.append(enrollmentDetailLine('Ordem da inscrição', details.ordem));
                if (details.posicao_lista) $details.append(enrollmentDetailLine('Posição na lista de espera', details.posicao_lista));
                $details.append(enrollmentDetailLine('Centro esportivo', details.local));
                $details.append(enrollmentDetailLine('Espaço', details.espaco));
                $details.append(enrollmentDetailLine('Dias', details.dias));
                $details.append(enrollmentDetailLine('Horário', details.horario));
                $details.append(enrollmentDetailLine('Tipo de inscrição', details.tipo_inscricao));
                $details.append(enrollmentDetailLine('Inscrição realizada em', details.inscrita_em));
                $details.append(enrollmentDetailLine('Público da inscrição', details.publico_alvo));
                if (details.excecao_condicao) $details.append(enrollmentDetailLine('Exceção etária autorizada por', details.excecao_condicao));
                if (details.motivo) $details.append(enrollmentDetailLine('Observação do status', details.motivo));
                if (details.temporada_encerrada) $details.append($('<p>', { class: 'alert-inline', text: 'Esta temporada está encerrada.' }));

                const $nextActions = $('<div>', { class: 'dashboard-course-enrollment-next-steps' });
                $nextActions.append($('<h4>', { text: 'Próximas ações' }));
                const $list = $('<ol>');
                const actions = Array.isArray(details.proximas_acoes) ? details.proximas_acoes : [];
                (actions.length ? actions : ['Acompanhe esta inscrição pelo painel.']).forEach(function (action) {
                    const $item = $('<li>');
                    if (Array.isArray(action)) {
                        action.forEach(function (part) {
                            const text = String((part && part.text) || '');
                            $item.append(part && part.highlight ? $('<strong>', { text: text }) : document.createTextNode(text));
                        });
                    } else {
                        $item.text(String(action || ''));
                    }
                    $list.append($item);
                });
                $nextActions.append($list);
                $body.append($details, $nextActions);
                $('#dashboard-course-enrollment-details-modal').removeClass('hidden').attr('aria-hidden', 'false');
            });

            $(document).on('click', '[data-dashboard-course-enrollment-close="1"], #dashboard-course-enrollment-details-modal', function (event) {
                if ($(event.target).is('#dashboard-course-enrollment-details-modal') || $(event.target).is('[data-dashboard-course-enrollment-close="1"]')) {
                    closeCourseEnrollmentDetailsModal();
                }
            });

            let pendingEnrollmentDeletionForm = null;

            function closeEnrollmentCancellationModal() {
                $('#dashboard-course-enrollment-cancel-modal').addClass('hidden').attr('aria-hidden', 'true');
                pendingEnrollmentCancellationForm = null;
            }

            $(document).on('submit', '[data-dashboard-enrollment-cancel="1"]', function (event) {
                event.preventDefault();
                pendingEnrollmentCancellationForm = this;
                const $form = $(this);
                $('#dashboard-course-enrollment-cancel-question').text('Deseja realmente cancelar definitivamente a inscrição de ' + String($form.attr('data-person-name') || 'esta pessoa') + ' na turma ' + String($form.attr('data-class-name') || '') + '?');
                $('#dashboard-course-enrollment-cancel-modal').removeClass('hidden').attr('aria-hidden', 'false');
            });

            $(document).on('click', '[data-dashboard-enrollment-cancel-close="1"], #dashboard-course-enrollment-cancel-modal', function (event) {
                if ($(event.target).is('#dashboard-course-enrollment-cancel-modal') || $(event.target).is('[data-dashboard-enrollment-cancel-close="1"]')) closeEnrollmentCancellationModal();
            });

            $(document).on('click', '[data-dashboard-enrollment-cancel-confirm="1"]', function () {
                if (!pendingEnrollmentCancellationForm) return;
                const $button = $(this).prop('disabled', true);
                const form = pendingEnrollmentCancellationForm;
                $.ajax({
                    url: enrollmentActionUrl(form), method: 'POST', data: new FormData(form),
                    processData: false, contentType: false, dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).done(function (response) {
                    if (!response || response.success === false) {
                        App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível cancelar a inscrição.'));
                        return;
                    }
                    closeEnrollmentCancellationModal();
                    if (response.panel_html) $('#dashboard-course-enrollments-panel').replaceWith(String(response.panel_html));
                    App.core.abrirPopup('sucesso', String(response.message || 'Inscrição cancelada definitivamente.'));
                }).fail(function (xhr) {
                    App.core.abrirPopup('erro', App.core.extrairMensagemErroAjax(xhr).mensagem);
                }).always(function () { $button.prop('disabled', false); });
            });

            function closeEnrollmentDeletionModal() {
                $('#dashboard-course-enrollment-delete-modal').addClass('hidden').attr('aria-hidden', 'true');
                pendingEnrollmentDeletionForm = null;
            }

            $(document).on('submit', '[data-dashboard-enrollment-delete="1"]', function (event) {
                event.preventDefault();
                pendingEnrollmentDeletionForm = this;
                const $form = $(this);
                $('#dashboard-course-enrollment-delete-question').text('Deseja excluir definitivamente a inscrição de ' + String($form.attr('data-person-name') || 'esta pessoa') + ' na turma ' + String($form.attr('data-class-name') || '') + '?');
                $('#dashboard-course-enrollment-delete-modal').removeClass('hidden').attr('aria-hidden', 'false');
            });

            $(document).on('click', '[data-dashboard-enrollment-delete-close="1"], #dashboard-course-enrollment-delete-modal', function (event) {
                if ($(event.target).is('#dashboard-course-enrollment-delete-modal') || $(event.target).is('[data-dashboard-enrollment-delete-close="1"]')) closeEnrollmentDeletionModal();
            });

            $(document).on('click', '[data-dashboard-enrollment-delete-confirm="1"]', function () {
                if (!pendingEnrollmentDeletionForm) return;
                const $button = $(this).prop('disabled', true);
                const form = pendingEnrollmentDeletionForm;
                $.ajax({
                    url: enrollmentActionUrl(form), method: 'POST', data: new FormData(form),
                    processData: false, contentType: false, dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).done(function (response) {
                    if (!response || response.success === false) {
                        closeEnrollmentDeletionModal();
                        App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível excluir a inscrição.'));
                        return;
                    }
                    closeEnrollmentDeletionModal();
                    if (response.panel_html) $('#dashboard-course-enrollments-panel').replaceWith(String(response.panel_html));
                    App.core.abrirPopup('sucesso', String(response.message || 'Inscrição excluída definitivamente.'));
                }).fail(function (xhr) {
                    closeEnrollmentDeletionModal();
                    App.core.abrirPopup('erro', App.core.extrairMensagemErroAjax(xhr).mensagem);
                }).always(function () { $button.prop('disabled', false); });
            });

            function openModal(html) {
                const $modal = getModal();
                const $content = getContent();

                if ($modal.length === 0 || $content.length === 0) {
                    return;
                }

                $content.html(String(html || ''));
                $modal.removeClass('hidden').attr('aria-hidden', 'false');
            }

            function focusConditionSection(conditionSlug) {
                const normalizedSlug = String(conditionSlug || '').trim().toLowerCase();

                if (!normalizedSlug) {
                    return;
                }

                const $content = getContent();
                const $target = $content.find('[data-condition-section="' + normalizedSlug + '"]').first();

                if ($target.length === 0) {
                    return;
                }

                $content.find('.dashboard-certificate-card.is-targeted').removeClass('is-targeted');
                $target.addClass('is-targeted');
                $target.find('input[type="file"]').prop('required', true);

                const targetElement = $target.get(0);
                if (targetElement && typeof targetElement.scrollIntoView === 'function') {
                    targetElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }

            function closeModal() {
                const $modal = getModal();
                const $content = getContent();

                if ($modal.length === 0 || $content.length === 0) {
                    return;
                }

                $modal.addClass('hidden').attr('aria-hidden', 'true');
                $content.html('');
            }

            function openDependentModal(html) {
                const $modal = getDependentModal();
                const $content = getDependentContent();

                if ($modal.length === 0 || $content.length === 0) {
                    return;
                }

                $content.html(String(html || ''));
                addDependentFieldHelp($content);
                $modal.removeClass('hidden').attr('aria-hidden', 'false');
            }

            function closeDependentModal() {
                susEditorSequence++;
                const $modal = getDependentModal();
                const $content = getDependentContent();

                if ($modal.length === 0 || $content.length === 0) {
                    return;
                }

                $modal.addClass('hidden').attr('aria-hidden', 'true');
                $content.html('');
            }

            function openDependentCreateModal() {
                const $modal = getDependentCreateModal();

                if ($modal.length === 0) {
                    return;
                }

                addDependentFieldHelp(getDependentCreateContent());
                $modal.removeClass('hidden').attr('aria-hidden', 'false');
            }

            addDependentFieldHelp($(document));

            function closeDependentCreateModal() {
                const $modal = getDependentCreateModal();
                const $content = getDependentCreateContent();
                const $form = $content.find('#dashboard-dependent-create-form');

                if ($modal.length === 0) {
                    return;
                }

                if ($form.length > 0) {
                    $form[0].reset();
                    $content.find('[data-condition-exclusive="1"]').prop('checked', false);
                    $content.find('[data-sexo-warning="1"]').addClass('hidden');
                }

                $modal.addClass('hidden').attr('aria-hidden', 'true');
            }

            function openHealthCertificatesModal(html) {
                const $modal = getHealthCertificatesModal();
                const $content = getHealthCertificatesContent();

                if ($modal.length === 0 || $content.length === 0) {
                    return;
                }

                $content.html(String(html || ''));
                $modal.removeClass('hidden').attr('aria-hidden', 'false');
            }

            function closeHealthCertificatesModal() {
                const $modal = getHealthCertificatesModal();
                const $content = getHealthCertificatesContent();

                if ($modal.length === 0 || $content.length === 0) {
                    return;
                }

                $modal.addClass('hidden').attr('aria-hidden', 'true');
                $content.html('');
            }

            function focusHealthCertificateSection(certificateType) {
                const normalizedType = String(certificateType || '').trim().toLowerCase();
                const $content = getHealthCertificatesContent();
                const $cards = $content.find('[data-health-certificate-section]');
                const $title = $content.find('#dashboard-health-certificates-modal-title');
                const $guidance = $content.find('[data-health-certificate-guidance="1"]').first();
                const personName = String($guidance.data('personName') || '').trim();

                $cards.removeClass('is-targeted hidden');
                $cards.find('input[type="file"]').prop('required', false);
                $content.find('input[name="target_certificate_type"]').val(normalizedType);

                if (!normalizedType) {
                    if ($title.length > 0) {
                        $title.text('Atualizar atestados');
                    }

                    if ($guidance.length > 0) {
                        $guidance.text(
                            'Envie ou atualize aqui os atestados clínico e dermatológico de ' + personName +
                            '. Ao enviar um novo PDF, o arquivo anterior do mesmo tipo será substituído e ficará em análise pela equipe.'
                        );
                    }
                    return;
                }

                const $target = $content.find('[data-health-certificate-section="' + normalizedType + '"]').first();

                if ($target.length === 0) {
                    return;
                }

                if ($title.length > 0) {
                    $title.text(
                        normalizedType === 'dermatologico'
                            ? 'Atualizar atestado dermatológico'
                            : 'Atualizar atestado clínico'
                    );
                }

                if ($guidance.length > 0) {
                    const certificateLabel = normalizedType === 'dermatologico'
                        ? 'atestado dermatológico'
                        : 'atestado clínico';

                    $guidance.text(
                        'Envie ou atualize aqui o ' + certificateLabel + ' de ' + personName +
                        '. Ao enviar um novo PDF, o arquivo anterior será substituído e ficará em análise pela equipe.'
                    );
                }

                $content.find('input[name="target_certificate_type"]').val(normalizedType);

                $content.find('.dashboard-certificate-card.is-targeted').removeClass('is-targeted');
                $cards.not($target).addClass('hidden');
                $target.addClass('is-targeted');

                const targetElement = $target.get(0);
                if (targetElement && typeof targetElement.scrollIntoView === 'function') {
                    targetElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }

            function showDependentPanel(panel) {
                const targetPanel = String(panel || 'view');
                const $content = getDependentContent();

                $content.find('[data-dependent-modal-panel]').addClass('hidden');
                $content.find('[data-dependent-modal-panel="' + targetPanel + '"]').removeClass('hidden');
                $content.find('[data-show-dependent-edit="1"]').toggleClass('hidden', targetPanel === 'edit');
                $content.find('#dashboard-dependent-save-footer').toggleClass('hidden', targetPanel !== 'edit');
            }

            function replaceHeaderAlerts(html) {
                const $region = $('#site-header-certificate-alerts-region');

                if ($region.length === 0) {
                    return;
                }

                $region.html(String(html || ''));
            }

            $(document).on('click', '[data-open-certificates-modal="1"]', function () {
                const personId = Number($(this).data('personId') || 0);
                const conditionSlug = String($(this).data('conditionSlug') || '').trim().toLowerCase();

                if (!personId) {
                    App.core.abrirPopup('erro', 'Não foi possível identificar a pessoa selecionada.');
                    return;
                }

                $.getJSON(App.core.buildUrl('/perfil/certificados/modal'), { person_id: personId })
                    .done(function (response) {
                        if (!response || response.success === false || !response.html) {
                            App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível carregar a documentação desta pessoa.'));
                            return;
                        }

                        openModal(response.html);
                        focusConditionSection(conditionSlug);
                    })
                    .fail(function (xhr) {
                        const erro = App.core.extrairMensagemErroAjax(xhr);
                        App.core.abrirPopup('erro', erro.mensagem);
                    });
            });

            function openSusEditor(personId) {
                const sequence=++susEditorSequence;
                $.getJSON(App.core.buildUrl('/dependentes/detalhe'),{person_id:personId}).done(function(response){
                    if(sequence!==susEditorSequence)return;
                    if (!response || response.success===false || !response.html) {App.core.abrirPopup('erro',String((response&&response.message)||'Não foi possível abrir os dados da pessoa.'));return;}
                    openDependentModal(response.html);showDependentPanel('edit');
                    window.requestAnimationFrame(function(){
                        const $field=getDependentContent().find('[name="numero_cartao_sus"]').first();
                        $field.closest('label').addClass('sus-card-highlight');
                        if($field.length){$field[0].scrollIntoView({behavior:'smooth',block:'center'});$field[0].focus({preventScroll:true});}
                    });
                }).fail(function(xhr){if(sequence===susEditorSequence)App.core.abrirPopup('erro',App.core.extrairMensagemErroAjax(xhr).mensagem);});
            }
            $(document).on('click','a[data-sus-person]',function(event){
                if(!getDependentModal().length)return;
                event.preventDefault();openSusEditor(Number($(this).attr('data-sus-person')));
            });
            const susPersonId=Number(new URLSearchParams(window.location.search).get('sus_pessoa')||0);
            if(susPersonId>0&&getDependentModal().length)openSusEditor(susPersonId);

            $(document).on('click', '[data-edit-responsible-whatsapp]', function (event) {
                event.preventDefault();
                const personId = Number($(this).attr('data-edit-responsible-whatsapp'));
                if (!personId) return;
                if (!window.confirm('Abrir o cadastro do responsável? Alterações ainda não salvas neste formulário serão descartadas.')) return;
                $.getJSON(App.core.buildUrl('/dependentes/detalhe'), { person_id: personId })
                    .done(function (response) {
                        if (!response || response.success === false || !response.html) {
                            App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível abrir o cadastro do responsável.'));
                            return;
                        }
                        openDependentModal(response.html);
                        showDependentPanel('edit');
                        window.requestAnimationFrame(function () {
                            const field = getDependentContent().find('[name="phone_whatsapp"]').get(0);
                            if (field) {
                                field.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                field.focus({ preventScroll: true });
                            }
                        });
                    }).fail(function (xhr) {
                        App.core.abrirPopup('erro', App.core.extrairMensagemErroAjax(xhr).mensagem);
                    });
            });

            $(document).on('click', '[data-open-dependent-modal="1"]', function () {
                const personId = Number($(this).data('personId') || 0);

                if (!personId) {
                    App.core.abrirPopup('erro', 'Não foi possível identificar a pessoa selecionada.');
                    return;
                }

                $.getJSON(App.core.buildUrl('/dependentes/detalhe'), { person_id: personId })
                    .done(function (response) {
                        if (!response || response.success === false || !response.html) {
                            App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível carregar os dados desta pessoa.'));
                            return;
                        }

                        openDependentModal(response.html);
                        showDependentPanel('view');
                    })
                    .fail(function (xhr) {
                        const erro = App.core.extrairMensagemErroAjax(xhr);
                        App.core.abrirPopup('erro', erro.mensagem);
                    });
            });

            $(document).on('click', '[data-open-dependent-create-modal="1"]', function () {
                openDependentCreateModal();
            });

            $(document).on('click', '[data-open-health-certificates-modal="1"]', function () {
                const personId = Number($(this).data('personId') || 0);
                const certificateType = String($(this).data('certificateType') || '').trim().toLowerCase();

                if (!personId) {
                    App.core.abrirPopup('erro', 'Não foi possível identificar a pessoa selecionada.');
                    return;
                }

                $.getJSON(App.core.buildUrl('/perfil/atestados/modal'), { person_id: personId })
                    .done(function (response) {
                        if (!response || response.success === false || !response.html) {
                            App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível carregar os atestados desta pessoa.'));
                            return;
                        }

                        openHealthCertificatesModal(response.html);
                        focusHealthCertificateSection(certificateType);
                    })
                    .fail(function (xhr) {
                        const erro = App.core.extrairMensagemErroAjax(xhr);
                        App.core.abrirPopup('erro', erro.mensagem);
                    });
            });

            $(document).on('click', '#dashboard-certificates-modal-close, #dashboard-certificates-modal-close-footer', function () {
                closeModal();
            });

            $(document).on('click', '#dashboard-certificates-modal', function (event) {
                if (event.target === this) {
                    closeModal();
                }
            });

            $(document).on('click', '#dashboard-dependent-modal-close, #dashboard-dependent-modal-close-footer', function () {
                closeDependentModal();
            });

            $(document).on('click', '#dashboard-dependent-create-modal-close, #dashboard-dependent-create-modal-close-footer', function () {
                closeDependentCreateModal();
            });

            $(document).on('click', '#dashboard-health-certificates-modal-close, #dashboard-health-certificates-modal-close-footer', function () {
                closeHealthCertificatesModal();
            });

            $(document).on('click', '#dashboard-dependent-modal', function (event) {
                if (event.target === this) {
                    closeDependentModal();
                }
            });

            $(document).on('click', '#dashboard-dependent-create-modal', function (event) {
                if (event.target === this) {
                    closeDependentCreateModal();
                }
            });

            $(document).on('click', '#dashboard-health-certificates-modal', function (event) {
                if (event.target === this) {
                    closeHealthCertificatesModal();
                }
            });

            $(document).on('click', '[data-show-dependent-edit="1"]', function () {
                showDependentPanel('edit');
            });

            $(document).on('click', '[data-locked-message]', function () {
                App.core.abrirPopup('informacao', $(this).attr('data-locked-message'));
            });

            $(document).on('submit', '.dashboard-certificate-form', async function (event) {
                event.preventDefault();

                const $form = $(this);
                const $submitButton = $form.find('button[type="submit"]').first();

                if ($form.data('upload-pending')) return;
                $form.data('upload-pending', true);
                $submitButton.prop('disabled', true);
                const uploadError = await App.core.verificarArquivosEnvio($form.find('input[type="file"]').toArray().flatMap(input => Array.from(input.files || [])), 'Selecione ao menos um arquivo PDF. O documento é obrigatório para enviar a condição para análise.');
                if (uploadError) { App.core.abrirPopup('erro', uploadError); $form.removeData('upload-pending'); $submitButton.prop('disabled', false); return; }
                const formData = new FormData($form[0]);

                $.ajax({
                    url: String($form.attr('action') || ''),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                }).done(function (response) {
                    if (!response || response.success === false || !response.html) {
                        App.core.abrirPopup('erro', App.core.extrairMensagemErroUpload({ status: 200, responseJSON: {message: String((response && response.message) || 'Não foi possível atualizar a documentação.')} }).mensagem);
                        return;
                    }

                    openModal(response.html);
                    replaceHeaderAlerts(response.header_alerts_html || '');
                    App.core.abrirPopup('sucesso', String(response.message || 'Documentação atualizada com sucesso.'));
                }).fail(function (xhr) {
                    const erro = App.core.extrairMensagemErroUpload(xhr);
                    App.core.abrirPopup('erro', erro.mensagem);
                }).always(function () {
                    $form.removeData('upload-pending');
                    $submitButton.prop('disabled', false);
                });
            });

            $(document).on('submit', '.dashboard-dependent-edit-form', function (event) {
                event.preventDefault();

                const $form = $(this);
                const $submitButton = $form.find('button[type="submit"]').first();
                const formData = new FormData($form[0]);

                $submitButton.prop('disabled', true);

                $.ajax({
                    url: String($form.attr('action') || ''),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                }).done(function (response) {
                    if (!response || response.success === false || !response.html) {
                        App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível atualizar os dados da pessoa.'));
                        return;
                    }

                    if (response.person_id && response.row_html) {
                        $('[data-dependent-row-id="' + String(response.person_id) + '"]').replaceWith(String(response.row_html));
                    }

                    if (typeof response.header_alerts_html==='string') replaceHeaderAlerts(response.header_alerts_html);
                    closeDependentModal();
                    App.core.abrirPopup('sucesso', String(response.message || 'Dependente atualizado com sucesso.'));
                }).fail(function (xhr) {
                    const erro = App.core.extrairMensagemErroAjax(xhr);
                    App.core.abrirPopup('erro', erro.mensagem);
                }).always(function () {
                    $submitButton.prop('disabled', false);
                });
            });

            $(document).on('submit', '.dashboard-dependent-create-form', function (event) {
                event.preventDefault();

                const $form = $(this);
                const $submitButton = $('#dashboard-dependent-create-modal-content').find('button[type="submit"][form="dashboard-dependent-create-form"]').first();
                const formData = new FormData($form[0]);

                $submitButton.prop('disabled', true);

                $.ajax({
                    url: String($form.attr('action') || ''),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                }).done(function (response) {
                    if (!response || response.success === false || !response.row_html) {
                        App.core.abrirPopup('erro', String((response && response.message) || 'Não foi possível salvar o dependente.'));
                        return;
                    }

                    const $dependents = $('#meus-dependentes .data-table tbody');
                    $dependents.find('[data-empty-dependents]').remove();
                    $dependents.append(String(response.row_html));
                    $('[data-dashboard-dependent-count]').text($dependents.children('[data-dependent-row-id]').length);
                    if (response.option_html) {
                        $('select[name="dependent_person_id"]').append(String(response.option_html));
                    }
                    if (typeof response.header_alerts_html === 'string') replaceHeaderAlerts(response.header_alerts_html);
                    closeDependentCreateModal();
                    App.core.abrirPopup('sucesso', String(response.message || 'Dependente salvo com sucesso.'), function () {
                        App.parQ.open(response.person_id, false);
                    });
                }).fail(function (xhr) {
                    const erro = App.core.extrairMensagemErroAjax(xhr);
                    App.core.abrirPopup('erro', erro.mensagem);
                }).always(function () {
                    $submitButton.prop('disabled', false);
                });
            });

            $(document).on('submit', '.dashboard-health-certificate-form', async function (event) {
                event.preventDefault();

                const $form = $(this);
                const $submitButton = $form.closest('.popup-card').find('button[type="submit"][form="dashboard-health-certificate-form"]').first();
                const targetCertificateType = String($form.find('input[name="target_certificate_type"]').val() || '').trim().toLowerCase();

                if ($form.data('upload-pending')) return;
                $form.data('upload-pending', true);
                $submitButton.prop('disabled', true);
                const uploadError = await App.core.verificarArquivosEnvio($form.find('input[type="file"]').toArray().filter(input => !targetCertificateType || input.name === targetCertificateType + '_arquivo').flatMap(input => Array.from(input.files || [])), 'Selecione o PDF do atestado que deseja atualizar. É obrigatório enviar um novo arquivo para solicitar a análise.');
                if (uploadError) { App.core.abrirPopup('erro', uploadError); $form.removeData('upload-pending'); $submitButton.prop('disabled', false); return; }
                const formData = new FormData($form[0]);

                $.ajax({
                    url: String($form.attr('action') || ''),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                }).done(function (response) {
                    if (!response || response.success === false || !response.html) {
                        App.core.abrirPopup('erro', App.core.extrairMensagemErroUpload({ status: 200, responseJSON: {message: String((response && response.message) || 'Não foi possível atualizar os atestados.')} }).mensagem);
                        return;
                    }

                    openHealthCertificatesModal(response.html);
                    focusHealthCertificateSection(targetCertificateType);
                    const personId = String(formData.get('person_id') || '');
                    getHealthCertificatesContent().find('[data-health-certificate-section]').each(function () {
                        const type = String($(this).attr('data-health-certificate-section') || '');
                        const $button = $('#documentacao-atestado-' + personId + '-' + type);
                        $button.closest('.dashboard-health-status-item').find('.dashboard-health-status-badge')
                            .replaceWith($(this).find('.dashboard-health-status-badge').first().clone());
                    });
                    App.core.abrirPopup('sucesso', String(response.message || 'Atestados atualizados com sucesso.'));
                }).fail(function (xhr) {
                    const erro = App.core.extrairMensagemErroUpload(xhr);
                    App.core.abrirPopup('erro', erro.mensagem);
                }).always(function () {
                    $form.removeData('upload-pending');
                    $submitButton.prop('disabled', false);
                });
            });
        }
    });

    window.App = App;
}(window, window.jQuery));
