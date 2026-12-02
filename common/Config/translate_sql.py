#!/usr/bin/env python3
"""T-SQL -> PostgreSQL for IDCC pages only. SQL and values are never logged."""
import json,sys,re
import sqlglot
from sqlglot import exp
from sqlglot.optimizer.scope import traverse_scope
from sqlglot.errors import ErrorLevel

def outside_quotes(sql,callback):
    # Preserve string literals and quoted identifiers, including percent signs in LIKE values.
    parts=re.split(r"('(?:''|[^'])*'|\"(?:\"\"|[^\"])*\"|\[(?:\]\]|[^\]])*\])",sql)
    return ''.join(value if index%2 else callback(value) for index,value in enumerate(parts))

def translate(sql,catalog,diagnostics=None):
    relations={}
    for item in catalog:
        key=item['name'].casefold()
        # Public business views win over raw SPC tables of the same name.
        if key not in relations or item['schema']=='public':relations[key]=item
    def normalize(chunk):
        chunk=chunk.replace('\u3000',' ').replace('\ufffd@',' ')
        chunk=re.sub(r'(?i)(\b(?:TRY_)?CONVERT\s*\(\s*)FLOAT(?!\s*\()\b',r'\1FLOAT(53)',chunk)
        chunk=re.sub(r'(?i)(\bAS\s+)FLOAT(?!\s*\()\b',r'\1FLOAT(53)',chunk)
        return chunk
    sql=outside_quotes(sql,normalize)
    trees=sqlglot.parse(sql,read='tsql',error_level=ErrorLevel.RAISE)
    output=[]
    for tree in trees:
        if tree is None:continue
        if isinstance(tree,exp.Set) and re.search(r'\bNOCOUNT\b',tree.sql(),re.I):continue
        alias_rel={};cte={c.alias_or_name.casefold() for c in tree.find_all(exp.CTE)}
        for table in list(tree.find_all(exp.Table)):
            if table.name.casefold() in cte:continue
            name=table.name
            relation=relations.get(name.casefold())
            if not relation:
                family=next((r for r in relations.values() if r['schema']=='public' and name.startswith(('FinishMachines_','Maintenance_')) and r['name'].startswith('FinishMachines_' if name.startswith('FinishMachines_') else 'Maintenance_')),None)
                if not isinstance(tree,exp.Query) or not family:raise ValueError('UNKNOWN_RELATION:'+name)
                # Missing optional machine-history sources are explicitly empty, never another machine's rows.
                fields=[exp.alias_(exp.Cast(this=exp.Null(),to=exp.DataType.build(c['type'])),c['name'],quoted=True) for c in family['columns']]
                empty=exp.Select(expressions=fields).where(exp.Boolean(this=False))
                alias=table.alias or name;table.replace(exp.Subquery(this=empty,alias=exp.TableAlias(this=exp.to_identifier(alias,quoted=True))))
                alias_rel[alias.casefold()]=family
                if diagnostics is not None:diagnostics.append('table:'+name)
                continue
            original_alias=table.alias or name
            alias_rel[original_alias.casefold()]=relation
            if not table.alias and original_alias!=relation['name']:
                table.set('alias',exp.TableAlias(this=exp.to_identifier(original_alias,quoted=True)))
            table.set('this',exp.to_identifier(relation['name'],quoted=True));table.set('db',exp.to_identifier(relation['schema'],quoted=True));table.set('catalog',None)
        def column_type(column):
            choices=[alias_rel.get(column.table.casefold())] if column.table else list(alias_rel.values())
            matches=[]
            for rel in choices:
                if rel:
                    for field in rel['columns']:
                        if field['name'].casefold()==column.name.casefold():matches.append(field)
            return matches[0]['type'] if matches else ''
        original_types={id(c):column_type(c) for c in tree.find_all(exp.Column)}
        inferred={'timestamp':re.compile(r'^(?:StartTime|EndTime|CreateDate|ConfirmDate|FinishDate|CreationTime|LogTimeStamp|DateTime|Time|UploadTime|IoDataUpdated)$',re.I),'numeric':re.compile(r'(?:Weight|Volume|Grams|Amount|Duration|Usage|Speed|Temperature|Pressure|Energy|Count|Capacity|Time)$',re.I)}
        scope_outputs={}
        for scope in traverse_scope(tree) or []:
            source_fields={}
            for alias,source in scope.sources.items():
                if isinstance(source,exp.Table):source_fields[alias.casefold()]=(relations.get(source.name.casefold()) or {}).get('columns',[])
                else:source_fields[alias.casefold()]=scope_outputs.get(id(source),[])
            projected={e.alias.casefold() for e in scope.expression.expressions if isinstance(e,exp.Alias)}
            for col in list(scope.columns):
                original=col.name
                if not col.table and original.casefold() in projected and col.parent is not scope.expression:continue
                choices=[source_fields.get(col.table.casefold(),[])] if col.table else list(source_fields.values())
                fields=[f for group in choices for f in group if f['name'].casefold()==original.casefold()]
                if fields:
                    original_types[id(col)]=fields[0]['type']
                    col.set('this',exp.to_identifier(fields[0]['name'],quoted=True))
                    if any(isinstance(v,exp.Table) and v.db=='information_schema' for v in scope.sources.values()) and col.parent is scope.expression and fields[0]['name']!=original:
                        col.replace(exp.alias_(col.copy(),original,quoted=True))
                elif source_fields and not col.is_star:
                    typ=next((t for t,pattern in inferred.items() if pattern.search(original)),'text')
                    parent=col.parent
                    if isinstance(parent,(exp.Sum,exp.Avg,exp.Mul,exp.Div,exp.Sub)) or isinstance(parent,(exp.EQ,exp.NEQ,exp.GT,exp.GTE,exp.LT,exp.LTE)) and isinstance(parent.expression if parent.this is col else parent.this,exp.Literal) and not (parent.expression if parent.this is col else parent.this).is_string:typ='numeric'
                    if diagnostics is not None:diagnostics.append(original)
                    null=exp.Cast(this=exp.Null(),to=exp.DataType.build(typ))
                    if col.parent is scope.expression:null=exp.alias_(null,original,quoted=True)
                    col.replace(null)
            outputs=[]
            if isinstance(scope.expression,exp.Union) and scope.set_operation_scopes:outputs=scope_outputs.get(id(scope.set_operation_scopes[0]),[])
            for projection in scope.expression.expressions:
                if isinstance(projection,exp.Star):outputs.extend(f for group in source_fields.values() for f in group)
                elif isinstance(projection,exp.Column) and projection.is_star:outputs.extend(source_fields.get(projection.table.casefold(),[]))
                else:
                    inner=projection.this if isinstance(projection,exp.Alias) else projection
                    typ=original_types.get(id(inner),'') if isinstance(inner,exp.Column) else ''
                    if isinstance(inner,(exp.Cast,exp.TryCast)):typ=inner.args['to'].sql(dialect='postgres')
                    if isinstance(inner,(exp.DateAdd,exp.DateSub)):typ='timestamp'
                    if isinstance(inner,exp.Window):typ='bigint'
                    outputs.append({'name':projection.alias_or_name,'type':typ or 'text'})
            scope_outputs[id(scope)]=outputs
        # Writes are not traversed as SELECT scopes; normalize their target columns too.
        for col in tree.find_all(exp.Column):
            typ=original_types.get(id(col)) or column_type(col)
            parent=col.parent
            numeric_parent=isinstance(parent,(exp.Sum,exp.Avg,exp.Mul,exp.Div,exp.Sub))
            if isinstance(parent,(exp.EQ,exp.NEQ,exp.GT,exp.GTE,exp.LT,exp.LTE)):
                other=parent.expression if parent.this is col else parent.this
                numeric_parent=(isinstance(other,exp.Literal) and not other.is_string or isinstance(other,exp.Column) and any(n in (original_types.get(id(other)) or column_type(other)).lower() for n in ('int','numeric','double','real')))
                if any(n in typ for n in ('timestamp','date')) and isinstance(other,exp.Literal) and other.is_string:
                    value=other.copy()
                    if value.this=='':value=exp.Literal.string('1900-01-01')
                    other.replace(exp.TryCast(this=value,to=exp.DataType.build('timestamp')))
            if numeric_parent and typ=='boolean':
                col.replace(exp.Cast(this=col.copy(),to=exp.DataType.build('integer')))
            if numeric_parent and typ.startswith(('text','character varying','varchar')):
                inner=col.copy();col.replace(exp.TryCast(this=inner,to=exp.DataType.build('numeric')))
        def expression_type(node):
            if isinstance(node,exp.Column):return original_types.get(id(node)) or column_type(node)
            if isinstance(node,(exp.Cast,exp.TryCast)):return node.args['to'].sql(dialect='postgres').lower()
            if isinstance(node,exp.Convert):return node.this.sql(dialect='postgres').lower()
            if isinstance(node,exp.TimeToStr):return 'text'
            if isinstance(node,(exp.DateAdd,exp.DateSub,exp.CurrentTimestamp)):return 'timestamp'
            if isinstance(node,(exp.Max,exp.Min,exp.Alias,exp.Subquery)):return expression_type(node.this)
            if isinstance(node,exp.Select) and node.expressions:return expression_type(node.expressions[0])
            return ''
        aliases={a.alias.casefold():a.alias for a in tree.find_all(exp.Alias)}
        for col in tree.find_all(exp.Column):
            if not (original_types.get(id(col)) or column_type(col)) and col.name.casefold() in aliases:col.set('this',exp.to_identifier(aliases[col.name.casefold()],quoted=True))
        for node in list(tree.find_all(exp.In)):
            if not node.expressions and not node.args.get('query'):
                node.replace(exp.Boolean(this=False));continue
            if expression_type(node.this).startswith(('text','character varying')) and node.expressions and all(isinstance(v,exp.Literal) and not v.is_string for v in node.expressions):node.set('this',exp.TryCast(this=node.this.copy(),to=exp.DataType.build('numeric')))
        for node in reversed(list(tree.find_all(exp.TimeStrToTime))):
            node.replace(exp.TryCast(this=node.this.copy(),to=exp.DataType.build('timestamp')))
        for node in reversed(list(tree.find_all(exp.DateDiff))):
            unit=str(node.args.get('unit') or 'DAY').lower()
            end=exp.TryCast(this=node.this.copy(),to=exp.DataType.build('timestamp'));start=exp.TryCast(this=node.expression.copy(),to=exp.DataType.build('timestamp'))
            aliases={'dd':'day','d':'day','hh':'hour','mi':'minute','n':'minute','ss':'second','s':'second','ww':'week','wk':'week','yy':'year','yyyy':'year','mm':'month','m':'month','qq':'quarter','q':'quarter','ms':'millisecond','mcs':'microsecond'};unit=aliases.get(unit,unit)
            def part(value,key):return exp.Extract(this=exp.Var(this=key.upper()),expression=value.copy())
            if unit in ('year','month','quarter'):
                if unit=='year':value=exp.Sub(this=part(end,'year'),expression=part(start,'year'))
                else:
                    count=12 if unit=='month' else 4
                    def offset(value):
                        month=part(value,'month')
                        if unit=='quarter':month=exp.Floor(this=exp.Div(this=exp.Paren(this=exp.Sub(this=month,expression=exp.Literal.number(1))),expression=exp.Literal.number(3)))
                        return exp.Add(this=exp.Mul(this=part(value,'year'),expression=exp.Literal.number(count)),expression=month)
                    value=exp.Sub(this=exp.Paren(this=offset(end)),expression=exp.Paren(this=offset(start)))
            else:
                if unit=='week':
                    day=exp.Interval(this=exp.Literal.string('1'),unit=exp.Var(this='DAY'));end=exp.Add(this=end,expression=day.copy());start=exp.Add(this=start,expression=day.copy())
                factor={'week':604800,'day':86400,'hour':3600,'minute':60,'second':1,'millisecond':0.001,'microsecond':0.000001}.get(unit)
                if factor is None:raise ValueError('Unsupported DATEDIFF unit')
                def trunc(value):return exp.Anonymous(this='date_trunc',expressions=[exp.Literal.string(unit),value])
                value=exp.Div(this=exp.Extract(this=exp.Var(this='EPOCH'),expression=exp.Sub(this=trunc(end),expression=trunc(start))),expression=exp.Literal.number(str(factor)))
            node.replace(exp.Cast(this=value,to=exp.DataType.build('bigint')))
        for node in reversed(list(tree.find_all(exp.Convert))):
            typ=node.this.copy();value=node.expression.copy();style=node.args.get('style')
            if any(k in typ.sql().upper() for k in ('CHAR','TEXT')) and style is not None:
                formats={'108':'%H:%M:%S','120':'%Y-%m-%d %H:%M:%S','121':'%Y-%m-%d %H:%M:%S.%f','112':'%Y%m%d','23':'%Y-%m-%d','103':'%d/%m/%Y','101':'%m/%d/%Y'}
                node.replace(exp.TimeToStr(this=exp.TryCast(this=value,to=exp.DataType.build('timestamp')),format=exp.Literal.string(formats.get(str(style),'%Y-%m-%d %H:%M:%S'))))
            else:node.replace(exp.Cast(this=value,to=typ))
        for node in reversed(list(tree.find_all(exp.EQ,exp.NEQ,exp.GT,exp.GTE,exp.LT,exp.LTE))):
            left,right=node.this,node.expression
            for value,other,side in [(left,right,'this'),(right,left,'expression')]:
                typ=expression_type(value)
                other_type=expression_type(other)
                if typ.startswith(('text','character varying')) and any(t in other_type for t in ('date','timestamp')):node.set(side,exp.TryCast(this=value.copy(),to=exp.DataType.build('date' if other_type=='date' else 'timestamp')))
                if any(t in typ.lower() for t in ('int','numeric','real','double')) and isinstance(other,exp.Literal) and other.is_string and other.this=='':other.replace(exp.Literal.number(0))
        for node in reversed(list(tree.find_all(exp.Anonymous))):
            if node.name.upper()=='PATINDEX' and len(node.expressions)==2 and isinstance(node.expressions[0],exp.Literal):
                pattern=node.expressions[0].this.strip('%').replace('_','.')
                node.replace(exp.Anonymous(this='regexp_instr',expressions=[exp.Cast(this=node.expressions[1].copy(),to=exp.DataType.build('text')),exp.Literal.string(pattern)]))
        for node in reversed(list(tree.find_all(exp.DateAdd,exp.DateSub))):
            value=node.this.copy()
            if isinstance(value,exp.Literal) and not value.is_string and value.this=='0':value=exp.Literal.string('1900-01-01')
            node.set('this',exp.TryCast(this=value,to=exp.DataType.build('timestamp')))
        for node in reversed(list(tree.find_all(exp.TimeToStr))):
            node.set('this',exp.TryCast(this=node.this.copy(),to=exp.DataType.build('timestamp')))
        for node in reversed(list(tree.find_all(exp.EQ,exp.NEQ,exp.GT,exp.GTE,exp.LT,exp.LTE))):
            for side,other in [('this','expression'),('expression','this')]:
                value=node.args.get(side);literal=node.args.get(other)
                if isinstance(value,(exp.Cast,exp.TryCast)) and isinstance(literal,exp.Literal) and literal.is_string and literal.this=='':
                    typ=value.args['to'].sql().upper()
                    if any(n in typ for n in ('INT','FLOAT','DOUBLE','DECIMAL','NUMERIC','REAL')):node.set(other,exp.Literal.number(0))
        for node in reversed(list(tree.find_all(exp.Cast))):
            typ=node.args['to'].sql().upper()
            if any(n in typ for n in ('FLOAT','DOUBLE','DECIMAL','NUMERIC','REAL','DATE','TIMESTAMP')):
                node.replace(exp.TryCast(this=node.this.copy(),to=node.args['to'].copy()))
        for node in tree.find_all(exp.Order):
            node.set('expressions',[o for o in node.expressions if not isinstance(o.this,exp.Literal) or not o.this.is_string])
            if not node.expressions:node.pop()
        for node in reversed(list(tree.find_all(exp.Replace,exp.Substring,exp.Trim,exp.StrPosition))):
            if node.this is not None:node.set('this',exp.Cast(this=node.this.copy(),to=exp.DataType.build('text')))
        for node in reversed(list(tree.find_all(exp.Round))):
            node.set('this',exp.Cast(this=node.this.copy(),to=exp.DataType.build('numeric')))
        for node in reversed(list(tree.find_all(exp.Div))):
            node.set('expression',exp.Nullif(this=node.expression.copy(),expression=exp.Literal.number(0)))
        for node in tree.find_all(exp.DataType):
            if node.this in (exp.DataType.Type.BINARY,exp.DataType.Type.VARBINARY):node.set('expressions',[])
        for select in tree.find_all(exp.Select):
            if not select.find_ancestor(exp.Union):continue
            for projection in list(select.expressions):
                if projection.alias_or_name.casefold() not in ('starttime','endtime','createdate','finishdate'):continue
                inner=projection.this if isinstance(projection,exp.Alias) else projection
                wrapped=exp.TryCast(this=inner.copy(),to=exp.DataType.build('timestamp'))
                projection.replace(exp.alias_(wrapped,projection.alias_or_name,quoted=True))
        def sqltype(e):
            if isinstance(e,(exp.CurrentTimestamp,exp.CurrentDate,exp.DateAdd,exp.DateSub,exp.TsOrDsToDate)):return 'date'
            if isinstance(e,exp.Column):return original_types.get(id(e)) or column_type(e)
            if isinstance(e,(exp.Cast,exp.TryCast)):return e.args['to'].sql().lower()
            return ''
        for node in reversed(list(tree.find_all(exp.Add,exp.Sub))):
            left,right=node.this,node.expression
            if isinstance(right,exp.Literal) and not right.is_string and any(k in sqltype(left).lower() for k in ('date','timestamp')):
                node.set('expression',exp.Mul(this=exp.Interval(this=exp.Literal.string('1'),unit=exp.Var(this='DAY')),expression=right.copy()))
            elif isinstance(node,exp.Add) and (isinstance(left,exp.Literal) and left.is_string or isinstance(right,exp.Literal) and right.is_string or any(x in sqltype(left).lower() for x in ('char','text')) or any(x in sqltype(right).lower() for x in ('char','text'))):
                node.replace(exp.Concat(expressions=[exp.Cast(this=left.copy(),to=exp.DataType.build('text')),exp.Cast(this=right.copy(),to=exp.DataType.build('text'))],safe=True,coalesce=False))
        # PostgreSQL has no native TRY_CAST; use soft input validation for supported scalar types.
        for node in tree.find_all(exp.Extract):
            if str(node.this).lower() not in ('epoch',):node.set('expression',exp.TryCast(this=node.expression.copy(),to=exp.DataType.build('timestamp')))
        for node in reversed(list(tree.find_all(exp.TryCast))):
            target=node.args['to'].sql(dialect='postgres');value=node.this.copy()
            text=exp.Cast(this=value.copy(),to=exp.DataType.build('text'))
            valid=exp.Anonymous(this='pg_input_is_valid',expressions=[text.copy(),exp.Literal.string(target)])
            replacement=exp.Case(ifs=[exp.If(this=valid,true=exp.Cast(this=text.copy(),to=node.args['to'].copy()))],default=exp.Null())
            node.replace(replacement)
        # PDO placeholder syntax differs from SQLGlot's psycopg output.
        rendered=tree.sql(dialect='postgres',identify=True,unsupported_level=ErrorLevel.RAISE)
        rendered=outside_quotes(rendered,lambda chunk:re.sub(r'%\(([A-Za-z_]\w*)\)s',r':\1',chunk).replace('%s','?'))
        output.append(rendered)
    return '; '.join(output) or 'SELECT 1 WHERE FALSE'

if __name__=='__main__':
    sys.stdin.reconfigure(encoding='utf-8')
    sys.stdout.reconfigure(encoding='utf-8')
    catalog=[]
    for line in sys.stdin:
        try:
            request=json.loads(line)
            if 'catalog' in request:catalog=request['catalog']
            missing=[]
            result={'ok':True,'sql':translate(request['sql'],catalog,missing),'missing_columns':sorted(set(missing))}
        except Exception as error:
            code='SQL_TRANSLATION_FAILED'
            if isinstance(error,ValueError) and str(error).startswith('UNKNOWN_RELATION:'):code='DATASET_UNAVAILABLE'
            result={'ok':False,'code':code}
        print(json.dumps(result,ensure_ascii=False),flush=True)
