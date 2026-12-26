<div class="footer">
    <div class="layui-row">
        <div class="layui-col-md8 layui-col-md-offset2 layui-col-sm12">
            <div style="text-align: center">{!! dujiaoka_config_get('footer') !!}</div>
            @if(dujiaoka_config_get('icp_number'))
                <p style="text-align: center">
                    <a href="{{ dujiaoka_config_get('icp_link') ?: 'https://beian.miit.gov.cn/' }}" target="_blank" rel="noopener noreferrer">
                        {{ dujiaoka_config_get('icp_number') }}
                    </a>
                </p>
            @endif
        </div>
    </div>
</div>
