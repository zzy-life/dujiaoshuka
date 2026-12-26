<!-- footer start-->
<footer class="footer p-3">
    <div class="row">
        <div class="col-12 text-center">
            @if(dujiaoka_config_get('icp_number'))
                <div class="author">
                    <a href="{{ dujiaoka_config_get('icp_link') ?: 'https://beian.miit.gov.cn/' }}" target="_blank" rel="noopener noreferrer">
                        {{ dujiaoka_config_get('icp_number') }}
                    </a>
                </div>
            @endif
            <div class="custom">
                {!! dujiaoka_config_get('footer') !!}
            </div>
        </div>
    </div>
</footer>
<!-- footer end-->
