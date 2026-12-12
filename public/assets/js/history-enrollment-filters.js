(function(window,$){
    'use strict';
    let request=null,sequence=0;
    $(document).on('click.enrollmentHistory','#dashboard-course-enrollments-panel [data-enrollment-season-filter] a',function(event){
        event.preventDefault();const version=++sequence;if(request)request.abort();
        const pageUrl=new URL(this.href,window.location.href),requestUrl=new URL(pageUrl);
        requestUrl.hash='';requestUrl.searchParams.set('painel','inscricoes');
        const $panel=$('#dashboard-course-enrollments-panel').attr('aria-busy','true');
        request=$.ajax({url:requestUrl.href,dataType:'json',cache:false}).done(function(response){
            if(version!==sequence)return;
            if(!response||!response.success||!response.html){App.core.abrirPopup('erro','Não foi possível consultar as inscrições.');return;}
            $panel.replaceWith(response.html);window.history.replaceState(window.history.state,'',pageUrl.href);
            $('#dashboard-course-enrollments-panel [aria-current="page"]').first().trigger('focus');
            $('#meus-agendamentos [data-booking-filter] a').each(function(){const link=new URL(this.href);link.searchParams.set('temporada_inscricoes',pageUrl.searchParams.get('temporada_inscricoes')||'0');this.href=link.href;});
        }).fail(function(xhr,status){if(status!=='abort'&&version===sequence)App.core.abrirPopup('erro',App.core.extrairMensagemErroAjax(xhr).mensagem);}).always(function(){if(version===sequence){request=null;$('#dashboard-course-enrollments-panel').removeAttr('aria-busy');}});
    });
}(window,window.jQuery));
