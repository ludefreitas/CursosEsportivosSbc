(function(window,$){
    'use strict';
    let request=null,sequence=0,person=null,opener=null,season=0;
    function close(){if($('#admin-person-enrollment-details-modal').length && !$('#admin-person-enrollment-details-modal').hasClass('hidden'))return;sequence++;if(request)request.abort();request=null;$('#admin-person-enrollments-modal').addClass('hidden').attr('aria-hidden','true');if(opener?.isConnected)opener.focus();}
    function load(selected){
        season=Number(selected)||0;const version=++sequence;if(request)request.abort();
        const $content=$('#admin-person-enrollments-content').attr('aria-busy','true');
        const endpoint=$('#admin-people-panel').attr('data-professor-view')==='1'?'/professor/pessoas/inscricoes':'/admin/pessoas/inscricoes';
        request=$.ajax({url:App.core.buildUrl(endpoint),dataType:'json',cache:false,data:{id:person,temporada_id:season}}).done(function(response){
            if(version!==sequence)return;
            if(!response||response.success!==true){showError('Não foi possível consultar as inscrições.');return;}
            const seasons=response.seasons||{},items=Array.isArray(response.enrollments)?response.enrollments:[];
            $content.empty();const $nav=$('<nav>',{class:'chips-wrap dashboard-history-filters','aria-label':'Temporadas das inscrições'});
            Object.keys(seasons).reverse().forEach(function(id){$nav.append($('<button>',{type:'button',class:'chip',text:seasons[id],'data-person-enrollment-season':id,'aria-pressed':Number(id)===Number(response.season)?'true':'false'}));});
            if(Object.keys(seasons).length)$content.append($nav);
            if(!Number(response.season)){$content.append($('<p>',{class:'muted',role:'status',text:Object.keys(seasons).length?'Selecione uma temporada para consultar as inscrições.':'Esta pessoa ainda não possui inscrições.'}));return;}
            if(!items.length){$content.append($('<p>',{class:'muted',text:'Nenhuma inscrição nesta temporada.'}));return;}
            const $list=$('<ul>',{class:'compact-history-list','aria-label':'Inscrições'});
            items.forEach(function(item){$list.append($('<li>',{'data-person-enrollment-row':item.id}).append(
                $('<span>',{text:[item.temporada_nome,item.turma_nome,item.local_apelido].map(v=>String(v||'-')).join(' - ')}),
                document.createTextNode(' - '),$('<button>',{type:'button',class:'link-button admin-person-link',text:'Detalhes','data-person-enrollment-details':'1'}).data('enrollment',item)
            ));});$content.append($list);
        }).fail(function(xhr,status){if(status!=='abort'&&version===sequence)showError(App.core.extrairMensagemErroAjax(xhr).mensagem);}).always(function(){if(version===sequence){request=null;$content.removeAttr('aria-busy');}});
    }
    function showError(message){$('#admin-person-enrollments-content').empty().append($('<p>',{class:'alert-inline',role:'alert',text:message}),$('<button>',{type:'button',class:'btn btn-secondary',text:'Tentar novamente','data-person-enrollments-retry':'1'}));}
    $(document).on('click.personEnrollments','[data-person-enrollments="1"]',function(event){event.preventDefault();person=$(this).attr('data-person-id');opener=this;$('#admin-person-enrollments-subtitle').text($(this).attr('data-person-name')||'');$('#admin-person-enrollments-content').empty().text('Carregando temporadas…');$('#admin-person-enrollments-modal').removeClass('hidden').attr('aria-hidden','false').find('[data-close-person-enrollments]').first().trigger('focus');load(0);});
    $(document).on('click.personEnrollments','[data-person-enrollment-season]',function(){load($(this).attr('data-person-enrollment-season'));});
    $(document).on('click.personEnrollments','[data-person-enrollments-retry]',function(){load(season);});
    $(document).on('click.personEnrollments','[data-close-person-enrollments],#admin-person-enrollments-modal',function(event){if(event.target===this||$(event.target).closest('[data-close-person-enrollments]').length)close();});
    $(document).on('keydown.personEnrollments','#admin-person-enrollments-modal',function(event){if(event.key==='Escape'){event.preventDefault();close();}});
}(window,window.jQuery));
